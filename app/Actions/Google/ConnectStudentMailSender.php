<?php

namespace App\Actions\Google;

use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as GoogleUser;

/**
 * Adds (or reconnects) a Gmail account to the Admin Officer's department
 * as a sender of student emails, from Google's OAuth callback. Only the
 * gmail.send permission is accepted and stored; the account can be any
 * Gmail or Google Workspace address, but never one used by another
 * department.
 */
class ConnectStudentMailSender
{
    /**
     * @throws ValidationException when the account cannot be added
     */
    public function handle(User $admin, GoogleUser $googleUser): StudentMailSender
    {
        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));

        if ($googleEmail === '') {
            $this->fail(__('Google did not tell us which account was chosen. Try again.'));
        }

        if (! in_array(GoogleAccount::GMAIL_SEND_SCOPE, $googleUser->approvedScopes, true)) {
            $this->fail(__('Google did not grant permission to send email. Connect again and allow "Send email on your behalf".'));
        }

        if (! $googleUser->refreshToken) {
            $this->fail(__('Google did not return offline access. Remove the portal from that Google account\'s permissions, then connect again.'));
        }

        $existing = StudentMailSender::query()->where('google_email', $googleEmail)->first();

        if ($existing !== null && $existing->department_id !== $admin->department_id) {
            $this->fail(__('This Gmail account is already used by another department.'));
        }

        $sender = StudentMailSender::updateOrCreate(['google_email' => $googleEmail], [
            'department_id' => $admin->department_id,
            'created_by' => $existing?->created_by ?? $admin->id,
            'access_token' => $googleUser->token,
            'refresh_token' => $googleUser->refreshToken,
            'token_expires_at' => $googleUser->expiresIn ? now()->addSeconds((int) $googleUser->expiresIn) : null,
            'scopes' => implode(' ', $googleUser->approvedScopes),
            'needs_reconnect' => false,
            'connected_at' => now(),
        ]);

        activity()
            ->causedBy($admin)
            ->performedOn($sender)
            ->withProperties(['google_email' => $googleEmail])
            ->log('student mail sender connected');

        return $sender;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['gmail' => $message]);
    }
}
