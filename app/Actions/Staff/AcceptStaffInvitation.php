<?php

namespace App\Actions\Staff;

use App\Enums\UserStatus;
use App\Models\User;

/**
 * Finishes an invitation: either by setting a password from the emailed
 * link or by signing in with Google. The token stops working afterwards.
 */
class AcceptStaffInvitation
{
    public static function findByToken(string $token): ?User
    {
        return User::query()
            ->where('invitation_token_hash', hash('sha256', $token))
            ->whereNull('invitation_accepted_at')
            ->where('invitation_expires_at', '>', now())
            ->where('status', '!=', UserStatus::Suspended)
            ->first();
    }

    public function handle(User $staff, ?string $password = null): void
    {
        $attributes = [
            'invitation_token_hash' => null,
            'invitation_accepted_at' => now(),
            'email_verified_at' => $staff->email_verified_at ?? now(),
        ];

        if ($password !== null) {
            $attributes['password'] = $password;
            $attributes['has_password'] = true;
        }

        $staff->forceFill($attributes)->save();

        activity()
            ->causedBy($staff)
            ->performedOn($staff)
            ->withProperties(['method' => $password !== null ? 'password' : 'google'])
            ->log('staff invitation accepted');
    }
}
