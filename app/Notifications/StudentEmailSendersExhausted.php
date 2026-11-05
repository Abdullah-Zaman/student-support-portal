<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Bell alert for the Admin Officer: student emails are waiting because
 * every sender account is full for today, or none is usable.
 */
class StudentEmailSendersExhausted extends Notification
{
    public function __construct(public bool $limitReached) {}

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
                ? __('Student emails are on hold: every sender account has reached its daily limit. They will be sent after the daily reset. Add or raise a sender account to send sooner.')
                : __('Student emails are on hold: no sender account is active and connected. Add or reconnect a Gmail sender account.'),
            'url' => route('admin.student-emails'),
        ];
    }
}
