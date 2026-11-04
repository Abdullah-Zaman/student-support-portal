<?php

namespace App\Policies;

use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceType;
use App\Models\CorrespondenceMessage;
use App\Models\User;

class CorrespondenceMessagePolicy
{
    /**
     * Reply to the sender only: someone who received the message, on an
     * open application, for a message with a portal sender or an imported email.
     */
    public function reply(User $user, CorrespondenceMessage $message): bool
    {
        return ($message->from_user_id !== null || $message->is_imported)
            && $message->from_user_id !== $user->id
            && $this->replyAll($user, $message);
    }

    /**
     * Reply to the sender and everyone else on the message. Only staff
     * who were on it (sender, To or CC) and can open the application,
     * never for a logged Registrar reply. Imported email replies follow the same rules.
     */
    public function replyAll(User $user, CorrespondenceMessage $message): bool
    {
        return in_array($message->type, [CorrespondenceType::Forward, CorrespondenceType::Reply, CorrespondenceType::Remark, CorrespondenceType::ImportedEmail], true)
            && ! $message->application->isFinal()
            && $user->can('viewCorrespondence', $message->application)
            && $message->participants()->whereKey($user->id)->exists();
    }

    /**
     * Only the sender may (re)send a message's email, since it goes out
     * from their own Gmail: after it failed, or while it waits for a
     * Gmail connection they now have.
     */
    public function retryEmail(User $user, CorrespondenceMessage $message): bool
    {
        if ($message->from_user_id !== $user->id || $message->author_id !== $user->id) {
            return false;
        }

        return $message->email_status === CorrespondenceEmailStatus::Failed
            || ($message->email_status === CorrespondenceEmailStatus::AwaitingGmail && $user->hasConnectedGmail());
    }
}
