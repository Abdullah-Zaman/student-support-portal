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
        return $this->mayReplyWithin($user, $message, $user->can('viewCorrespondence', $message->application), all: false);
    }

    /**
     * Reply to the sender and everyone else on the message. Only staff
     * who were on it (sender, To or CC) and can open the application,
     * never for a logged Registrar reply. Imported email replies follow the same rules.
     */
    public function replyAll(User $user, CorrespondenceMessage $message): bool
    {
        return $this->mayReplyWithin($user, $message, $user->can('viewCorrespondence', $message->application));
    }

    /**
     * Reply or Reply all on a message when the caller has already
     * decided once whether the viewer may open its application, so a list
     * of messages does not repeat that check (and its query) per row.
     * Eager-load the participants relation to avoid a query per message too.
     */
    public function mayReplyWithin(User $user, CorrespondenceMessage $message, bool $canOpenApplication, bool $all = true): bool
    {
        if (! $all && ! ($message->from_user_id !== null || $message->is_imported)) {
            return false;
        }

        if (! $all && $message->from_user_id === $user->id) {
            return false;
        }

        return $canOpenApplication
            && in_array($message->type, [CorrespondenceType::Forward, CorrespondenceType::Reply, CorrespondenceType::Remark, CorrespondenceType::ImportedEmail], true)
            && ! $message->application->isFinal()
            && ($message->relationLoaded('participants')
                ? $message->participants->contains('id', $user->id)
                : $message->participants()->whereKey($user->id)->exists());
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
