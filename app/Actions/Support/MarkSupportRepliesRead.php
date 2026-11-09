<?php

namespace App\Actions\Support;

use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;
use App\Models\User;
use App\Notifications\SupportRequestReplied;
use App\Notifications\SupportRequestUpdated;

/**
 * Marks the other side's messages on a request as read by this user (the
 * sender then sees "Seen") and clears the matching bell notifications.
 * Pass no request to mark everything the user has unread.
 */
class MarkSupportRepliesRead
{
    public function handle(User $user, ?SupportRequest $supportRequest = null): void
    {
        SupportRequestMessage::query()
            ->unreadFor($user)
            ->when($supportRequest, fn ($query) => $query->where('support_request_id', $supportRequest->id))
            ->update(['read_at' => now()]);

        $user->unreadNotifications()
            ->whereIn('type', [SupportRequestUpdated::class, SupportRequestReplied::class])
            ->get()
            ->when($supportRequest, fn ($notifications) => $notifications->filter(fn ($n) => ($n->data['support_request_id'] ?? null) === $supportRequest->id))
            ->each->markAsRead();
    }
}
