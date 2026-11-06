<?php

namespace App\Actions\Mailbox;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Run when a Super Admin changes a staff member's email: the account is a
 * new identity, so every signed-in session ends and the linked Gmail (and
 * the mailbox switch) is revoked and removed until it is connected again.
 */
class EndStaffAccessOnEmailChange
{
    public function __construct(private SetMailboxAccess $mailboxAccess) {}

    public function handle(User $actor, User $user): void
    {
        if (SetMailboxAccess::hasAccessToClear($user)) {
            $this->mailboxAccess->handle($actor, $user, false);
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
