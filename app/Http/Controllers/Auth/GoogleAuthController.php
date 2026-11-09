<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Google\ConnectGmailAccount;
use App\Actions\Google\ConnectStudentMailSender;
use App\Actions\Google\ResolveGoogleSignIn;
use App\Actions\Staff\AcceptStaffInvitation;
use App\Http\Controllers\Controller;
use App\Models\GoogleAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as GoogleUser;
use LogicException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Google OAuth through one callback URL: "login" is the single sign-in
 * for every role (openid, email and profile only) and "connect" links a
 * staff member's Gmail (gmail.send and gmail.readonly, offline access,
 * with incremental authorization) and "mailbox" adds gmail.modify for the
 * users the Super Admin enabled the mailbox for. Never mail.google.com.
 */
class GoogleAuthController extends Controller
{
    private const INTENT_SESSION_KEY = 'google_oauth_intent';

    public const REGISTRATION_SESSION_KEY = 'student_google_registration';

    public function connect(Request $request): SymfonyRedirectResponse
    {
        Gate::authorize('manage-gmail');

        $request->session()->put(self::INTENT_SESSION_KEY, 'connect');

        return $this->google()
            ->scopes([GoogleAccount::GMAIL_SEND_SCOPE, GoogleAccount::GMAIL_READONLY_SCOPE])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
                'login_hint' => $request->user()->email,
            ])
            ->redirect();
    }

    /**
     * Connect the in-portal mailbox: gmail.modify only (added to what the
     * user already granted), with PKCE and the OAuth state check. Only for
     * users the Super Admin switched the mailbox on for.
     */
    public function connectMailbox(Request $request): SymfonyRedirectResponse
    {
        Gate::authorize('use-mailbox');

        $request->session()->put(self::INTENT_SESSION_KEY, 'mailbox');

        return $this->google()
            ->enablePKCE()
            ->scopes([GoogleAccount::GMAIL_MODIFY_SCOPE])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
                'login_hint' => $request->user()->email,
            ])
            ->redirect();
    }

    /**
     * Add a Gmail account the department sends student emails from.
     * Asks for gmail.send only, never read access.
     */
    public function connectSender(Request $request): SymfonyRedirectResponse
    {
        Gate::authorize('manage-student-emails');

        $request->session()->put(self::INTENT_SESSION_KEY, 'sender');

        return $this->google()
            ->scopes([GoogleAccount::GMAIL_SEND_SCOPE])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent select_account',
            ])
            ->redirect();
    }

    public function login(Request $request): SymfonyRedirectResponse
    {
        $request->session()->put(self::INTENT_SESSION_KEY, 'login');

        return $this->google()
            ->setScopes(['openid', 'email', 'profile'])
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(Request $request): Response
    {
        $intent = $request->session()->pull(self::INTENT_SESSION_KEY);

        if ($intent === 'connect' && $request->user() !== null) {
            return $this->finishConnect($request);
        }

        if ($intent === 'mailbox' && $request->user() !== null) {
            return $this->finishMailbox($request);
        }

        if ($intent === 'sender' && $request->user() !== null) {
            return $this->finishSender($request);
        }

        if ($intent === 'login' && $request->user() === null) {
            return $this->finishLogin($request);
        }

        return redirect()->route($request->user() ? 'profile.edit' : 'login');
    }

    private function finishConnect(Request $request): RedirectResponse
    {
        Gate::authorize('manage-gmail');

        $googleUser = $this->googleUser($request);

        if (! $googleUser instanceof GoogleUser) {
            return redirect()->route('profile.edit')->with('gmail_error', __('Gmail was not connected. Google sign-in was cancelled or did not finish.'));
        }

        try {
            app(ConnectGmailAccount::class)->handle($request->user(), $googleUser);
        } catch (ValidationException $exception) {
            return redirect()->route('profile.edit')->with('gmail_error', $exception->validator->errors()->first());
        }

        return redirect()->route('profile.edit')->with('gmail_status', $request->user()->googleAccount()->first()?->hasReadScope()
            ? __('Gmail connected. Forwards will be emailed from this account, and replies will be imported into the portal.')
            : __('Gmail connected. Forwards will be emailed from this account. Replies are not imported because read access was not allowed: reconnect and allow it to receive replies.'));
    }

    private function finishMailbox(Request $request): RedirectResponse
    {
        Gate::authorize('use-mailbox');

        $googleUser = $this->googleUser($request, pkce: true);

        if (! $googleUser instanceof GoogleUser) {
            return redirect()->route('profile.edit')->with('gmail_error', __('The mailbox was not connected. Google sign-in was cancelled or did not finish.'));
        }

        try {
            app(ConnectGmailAccount::class)->handle($request->user(), $googleUser, mailbox: true);
        } catch (ValidationException $exception) {
            return redirect()->route('profile.edit')->with('gmail_error', $exception->validator->errors()->first());
        }

        return redirect()->route('profile.edit')->with('gmail_status', __('Mailbox connected.'));
    }

    private function finishSender(Request $request): RedirectResponse
    {
        Gate::authorize('manage-student-emails');

        $googleUser = $this->googleUser($request);

        if (! $googleUser instanceof GoogleUser) {
            return redirect()->route('admin.student-emails')->with('sender_error', __('The sender account was not added. Google sign-in was cancelled or did not finish.'));
        }

        try {
            $sender = app(ConnectStudentMailSender::class)->handle($request->user(), $googleUser);
        } catch (ValidationException $exception) {
            return redirect()->route('admin.student-emails')->with('sender_error', $exception->validator->errors()->first());
        }

        return redirect()->route('admin.student-emails')->with('sender_status', __(':email is connected and will send student emails.', ['email' => $sender->google_email]));
    }

    private function finishLogin(Request $request): Response
    {
        $googleUser = $this->googleUser($request);

        if ($googleUser === null) {
            return redirect()->route('login')->withErrors(['email' => __('Google sign-in was cancelled or did not finish. Try again.')]);
        }

        try {
            $user = app(ResolveGoogleSignIn::class)->handle($googleUser);
        } catch (ValidationException $exception) {
            return redirect()->route('login')->withErrors($exception->errors());
        }

        if ($user === null) {
            $request->session()->put(self::REGISTRATION_SESSION_KEY, [
                'email' => strtolower(trim((string) $googleUser->getEmail())),
                'name' => (string) $googleUser->getName(),
            ]);

            return redirect()->route('register');
        }

        if ($user->invited_at !== null && $user->invitation_accepted_at === null) {
            app(AcceptStaffInvitation::class)->handle($user);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return app(LoginResponse::class)->toResponse($request);
    }

    /**
     * Null when the user denied access or the OAuth state did not match.
     * With $pkce the stored code verifier is sent in the token exchange;
     * it must match the intent that started the flow.
     */
    private function googleUser(Request $request, bool $pkce = false): ?SocialiteUser
    {
        if ($request->filled('error')) {
            return null;
        }

        try {
            $provider = Socialite::driver('google');

            if ($pkce && $provider instanceof AbstractProvider) {
                $provider->enablePKCE();
            }

            return $provider->user();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The Google OAuth 2 driver, for scopes() and with() on the redirect.
     */
    private function google(): AbstractProvider
    {
        $provider = Socialite::driver('google');

        if (! $provider instanceof AbstractProvider) {
            throw new LogicException('The Google Socialite driver must be an OAuth 2 provider.');
        }

        return $provider;
    }
}
