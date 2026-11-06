<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Bell alert for the Super Admins: a mailbox user is sending unusually
 * much. Carries counts only, never addresses, subjects or content.
 */
class UnusualMailboxSending extends Notification
{
    public function __construct(public int $userId, public int $sentLastHour, public bool $limitReached) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'message' => $this->limitReached
                ? __('A mailbox user reached their sending limit (:count emails in the last hour).', ['count' => $this->sentLastHour])
                : __('A mailbox user has sent :count emails in the last hour.', ['count' => $this->sentLastHour]),
            'user_id' => $this->userId,
        ];
    }
}
