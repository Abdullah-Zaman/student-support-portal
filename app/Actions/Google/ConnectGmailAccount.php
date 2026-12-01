<?php

namespace App\Actions\Google;

use App\Actions\Correspondence\QueueCorrespondenceEmail;
use App\Enums\RoleName;
use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use App\Models\User;
use App\Support\Gmail\GmailSender;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as GoogleUser;

/**
 * Stores (or replaces) a staff member's Gmail connection from Google's
 * OAuth callback. The Google account must be the staff member's portal
 * email, unless email mismatch is allowed (never in production). A Super
 * Admin may connect any Google account. Any
 * correspondence they wrote while Gmail was not connected is then queued
 * for sending.
 */
class ConnectGmailAccount
{
    public function __construct(private QueueCorrespondenceEmail $queueCorrespondenceEmail, private GmailSender $gmail) {}

    /**
     * @throws ValidationException when the account cannot be connected
     */
    public function handle(User $user, GoogleUser $googleUser, bool $mailbox = false): GoogleAccount
    {
        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));

        $mayUseAnyEmail = $user->hasRole(RoleName::SuperAdmin->value);

        if (! $mayUseAnyEmail && $googleEmail !== strtolower($user->email) && ($mailbox || ! self::allowsEmailMismatch())) {
            if ($mailbox) {
                $this->revokeRejected($googleUser);
            }

            $this->fail(__('Connect the Google account for your portal email (:email).', ['email' => $user->email]));
        }

        $alreadyUsed = GoogleAccount::query()
            ->where('google_email', $googleEmail)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($alreadyUsed) {
            $this->revokeRejected($googleUser);

            $this->fail(__('This Google account is already connected to another portal account.'));
        }

        $approvedScopes = $googleUser->approvedScopes;

        if (in_array(GoogleAccount::GMAIL_MODIFY_SCOPE, $approvedScopes, true) && ! $user->canUseMailbox()) {
            $this->revokeRejected($googleUser);

            $this->fail(__('The mailbox is not enabled for your account.'));
        }

        if ($mailbox && ! in_array(GoogleAccount::GMAIL_MODIFY_SCOPE, $approvedScopes, true)) {
            $this->revokeRejected($googleUser);
            $this->fail(__('Google did not grant mailbox access. Connect again and allow the portal to manage your Gmail.'));
        }

        if (! $mailbox && ! in_array(GoogleAccount::GMAIL_SEND_SCOPE, $approvedScopes, true)) {
            $this->revokeRejected($googleUser);
            $this->fail(__('Google did not grant permission to send email. Connect again and allow "Send email on your behalf".'));
        }

        if (! $googleUser->refreshToken) {
            $this->revokeRejected($googleUser);
            $this->fail(__('Google did not return offline access. Remove the portal from your Google account permissions, then connect again.'));
        }

        $account = GoogleAccount::updateOrCreate(['user_id' => $user->id], [
            'google_email' => $googleEmail,
            'access_token' => $googleUser->token,
            'refresh_token' => $googleUser->refreshToken,
            'token_expires_at' => $googleUser->expiresIn ? now()->addSeconds((int) $googleUser->expiresIn) : null,
            'scopes' => implode(' ', $approvedScopes),
            'needs_reconnect' => false,
            'connected_at' => now(),
        ]);

        activity()
            ->causedBy($user)
            ->performedOn($account)
            ->withProperties(['google_email' => $googleEmail, 'mailbox' => $mailbox, 'scopes' => $approvedScopes])
            ->log('gmail connected');

        $user->unsetRelation('googleAccount');
        $this->queueCorrespondenceEmail->pendingFor($user);

        if (in_array(GoogleAccount::GMAIL_SEND_SCOPE, $approvedScopes, true) && $user->department_id !== null) {
            $this->ensureStudentMailSender($user, $googleUser, $googleEmail);
        }

        return $account;
    }

    /**
     * Only for local testing with personal Gmail accounts: never in
     * production, whatever GOOGLE_ALLOW_EMAIL_MISMATCH says.
     */
    public static function allowsEmailMismatch(): bool
    {
        return (bool) config('google.allow_email_mismatch') && ! app()->isProduction();
    }

    /**
     * When a staff member connects Gmail with the send scope, also register
     * it as a student email sender so the department can send student
     * notifications without a separate "Connect sender" step.
     */
    private function ensureStudentMailSender(User $user, GoogleUser $googleUser, string $googleEmail): void
    {
        $sender = StudentMailSender::firstOrNew(['google_email' => $googleEmail]);

        if ($sender->exists && $sender->department_id !== $user->department_id) {
            return;
        }

        if (! $sender->exists) {
            $sender->created_by = $user->id;
        }

        $sender->fill([
            'department_id' => $user->department_id,
            'access_token' => $googleUser->token,
            'refresh_token' => $googleUser->refreshToken,
            'token_expires_at' => $googleUser->expiresIn ? now()->addSeconds((int) $googleUser->expiresIn) : null,
            'scopes' => implode(' ', $googleUser->approvedScopes),
            'needs_reconnect' => false,
            'connected_at' => now(),
        ])->save();

        activity()
            ->causedBy($user)
            ->performedOn($sender)
            ->withProperties(['google_email' => $googleEmail, 'auto_registered' => true])
            ->log('student mail sender auto-registered from gmail connect');
    }

    private function revokeRejected(GoogleUser $googleUser): void
    {
        $token = $googleUser->refreshToken ?: $googleUser->token;

        if ($token) {
            $this->gmail->revokeToken($token);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['gmail' => $message]);
    }
}
