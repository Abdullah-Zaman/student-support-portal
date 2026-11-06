<?php

namespace App\Actions\Mailbox;

use App\Models\User;
use App\Support\Gmail\GmailSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Switches the in-portal mailbox on or off for one user. Switching it
 * off is the kill switch: the Gmail token is revoked at Google and
 * deleted from the portal.
 */
class SetMailboxAccess
{
    public function __construct(private GmailSender $gmail) {}

    /**
     * Whether this user still has the mailbox switch on or a Gmail token
     * that the kill switch should clear.
     */
    public static function hasAccessToClear(User $target): bool
    {
        return $target->mailbox_enabled || $target->googleAccount()->exists();
    }

    /**
     * Returns false only when a token existed and Google did not confirm
     * its revocation. The token is deleted from the portal either way.
     *
     * @throws ValidationException when the user's role cannot have a mailbox
     */
    public function handle(User $actor, User $target, bool $enabled): bool
    {
        if ($enabled && ! $target->isMailboxEligible()) {
            throw ValidationException::withMessages([
                'mailbox' => __('This account cannot have a mailbox.'),
            ]);
        }

        $account = $enabled ? null : $target->googleAccount()->first();
        $revoked = $account === null || $this->gmail->revoke($account);

        DB::transaction(function () use ($target, $enabled, $account): void {
            $target->forceFill(['mailbox_enabled' => $enabled])->save();
            $account?->delete();
        });

        $target->unsetRelation('googleAccount');

        activity()
            ->causedBy($actor)
            ->performedOn($target)
            ->withProperties($enabled ? [] : ['google_revoked' => $revoked])
            ->log($enabled ? 'mailbox enabled' : 'mailbox disabled');

        return $revoked;
    }
}
