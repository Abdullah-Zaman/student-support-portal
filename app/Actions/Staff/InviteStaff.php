<?php

namespace App\Actions\Staff;

use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Str;

/**
 * Emails a staff member a one-time "Set your password" link that works for
 * 72 hours. Only a hash of the token is stored, and sending again replaces
 * the hash, so the older link stops working. No password is ever shown or sent.
 */
class InviteStaff
{
    public const VALID_HOURS = 72;

    /**
     * When $passwordSet is true the Super Admin already chose a password, so
     * no link is created: the email only tells the person that their account
     * exists and that a password has been set for them.
     */
    public function handle(User $actor, User $staff, bool $resend = false, bool $passwordSet = false): void
    {
        if ($passwordSet) {
            $staff->forceFill([
                'invitation_token_hash' => null,
                'invited_at' => now(),
                'invitation_expires_at' => null,
                'invitation_accepted_at' => now(),
                'email_verified_at' => $staff->email_verified_at ?? now(),
            ])->save();

            $staff->notify(new StaffInvitation(null));
        } else {
            $token = Str::random(64);

            $staff->forceFill([
                'invitation_token_hash' => hash('sha256', $token),
                'invited_at' => now(),
                'invitation_expires_at' => now()->addHours(self::VALID_HOURS),
                'invitation_accepted_at' => null,
            ])->save();

            $staff->notify(new StaffInvitation($token));
        }

        activity()
            ->causedBy($actor)
            ->performedOn($staff)
            ->log($resend ? 'staff invitation resent' : 'staff invitation sent');
    }
}
