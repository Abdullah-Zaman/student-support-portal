<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Bell alert for a mailbox user whose queued email could not be sent. It
 * names no recipient or subject; the email stays in Gmail Drafts.
 */
class MailboxSendFailed extends Notification
{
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
            'message' => __('Your email could not be sent. It is saved in your Gmail Drafts: open it from Drafts and send it again.'),
        ];
    }
}
