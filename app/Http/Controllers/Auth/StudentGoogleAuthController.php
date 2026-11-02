<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Google\ResolveStudentForGoogleSignIn;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use LogicException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * "Continue with Google" for students: openid, email and profile only,
 * never a Gmail scope. Returns through the shared Google callback URL,
 * which hands over here when the session carries the student intent.
 */
class StudentGoogleAuthController extends Controller
{
    public const INTENT = 'student';

    public const REGISTRATION_SESSION_KEY = 'student_google_registration';

    public function redirect(Request $request): SymfonyRedirectResponse
    {
        $request->session()->put('google_oauth_intent', self::INTENT);

        $provider = Socialite::driver('google');

        if (! $provider instanceof AbstractProvider) {
            throw new LogicException('The Google Socialite driver must be an OAuth 2 provider.');
        }

        return $provider
            ->setScopes(['openid', 'email', 'profile'])
            ->with(['prompt' => 'select_account', 'hd' => 'superior.edu.pk'])
            ->redirect();
    }

    public function finish(Request $request): Response
    {
        $googleUser = $this->googleUser($request);

        if ($googleUser === null) {
            return redirect()->route('login')->withErrors(['email' => __('Google sign-in was cancelled or did not finish. Try again.')]);
        }

        try {
            $user = app(ResolveStudentForGoogleSignIn::class)->handle($googleUser);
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

        Auth::login($user);
        $request->session()->regenerate();

        return app(LoginResponse::class)->toResponse($request);
    }

    /**
     * Null when the user denied access or the OAuth state did not match.
     */
    private function googleUser(Request $request): ?SocialiteUser
    {
        if ($request->filled('error')) {
            return null;
        }

        try {
            return Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
