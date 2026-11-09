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

    public function handle(User $actor, User $staff, bool $resend = false): void
    {
        $token = Str::random(64);

        $staff->forceFill([
            'invitation_token_hash' => hash('sha256', $token),
            'invited_at' => now(),
            'invitation_expires_at' => now()->addHours(self::VALID_HOURS),
            'invitation_accepted_at' => null,
        ])->save();

        $staff->notify(new StaffInvitation($token));

        activity()
            ->causedBy($actor)
            ->performedOn($staff)
            ->log($resend ? 'staff invitation resent' : 'staff invitation sent');
    }
}
