<?php

namespace App\Policies;

use App\Models\CorrespondenceAttachment;
use App\Models\User;

class CorrespondenceAttachmentPolicy
{
    /**
     * Only the two participants of the conversation the file was sent
     * in; never a student, the Super Admin or another staff member. A
     * file of an imported email additionally needs the viewer to have
     * been its sender, To or CC.
     */
    public function view(User $user, CorrespondenceAttachment $attachment): bool
    {
        $message = $attachment->message;
        $conversation = $message->conversation;

        if ($conversation === null || ! $user->can('view', $conversation)) {
            return false;
        }

        return ! $message->is_imported
            || $message->participants()->whereKey($user->id)->exists();
    }
}
