<?php

namespace App\Policies;

use App\Models\CorrespondenceAttachment;
use App\Models\User;

class CorrespondenceAttachmentPolicy
{
    /**
     * Only the sender, To and CC of the message the file belongs to;
     * never a student, the Super Admin or another staff member.
     */
    public function view(User $user, CorrespondenceAttachment $attachment): bool
    {
        $message = $attachment->message;
        $conversation = $message->conversation;

        if ($conversation === null || ! $user->can('view', $conversation)) {
            return false;
        }

        return $message->participants()->whereKey($user->id)->exists();
    }
}
