<?php

namespace App\Actions\Mailbox;

use App\Models\User;
use App\Support\Gmail\GmailSender;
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
     * @throws ValidationException when the user's role cannot have a mailbox
     */
    public function handle(User $actor, User $target, bool $enabled): void
    {
        if ($enabled && ! $target->isMailboxEligible()) {
            throw ValidationException::withMessages([
                'mailbox' => __('This account cannot have a mailbox.'),
            ]);
        }

        $target->forceFill(['mailbox_enabled' => $enabled])->save();

        if (! $enabled) {
            $account = $target->googleAccount()->first();

            if ($account !== null) {
                $this->gmail->revoke($account);
                $account->delete();
                $target->unsetRelation('googleAccount');
            }
        }

        activity()
            ->causedBy($actor)
            ->performedOn($target)
            ->log($enabled ? 'mailbox enabled' : 'mailbox disabled');
    }
}
