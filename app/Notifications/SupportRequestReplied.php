<?php

namespace App\Notifications;

use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * The Super Admin's bell entry when a reporter replies on a support
 * request. Database only; the reply text stays in the portal.
 */
class SupportRequestReplied extends Notification
{
    use Queueable;

    public function __construct(public SupportRequest $supportRequest) {}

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
            'support_request_id' => $this->supportRequest->id,
            'message' => __(':name replied on the support request: :subject', [
                'name' => $this->supportRequest->reporter->name,
                'subject' => $this->supportRequest->subject,
            ]),
            'url' => route('super-admin.support.show', $this->supportRequest),
        ];
    }
}
