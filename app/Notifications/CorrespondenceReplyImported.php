<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Enums\CorrespondenceParty;
use App\Models\Application;
use App\Models\CorrespondenceMessage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * A staff member gets a database notification when a reply that arrived by
 * email was imported into an application's correspondence thread and they
 * were on it. Only a pointer: the content stays in the thread.
 */
class CorrespondenceReplyImported extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public function __construct(public Application $application, public CorrespondenceMessage $message) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $number = $this->application->application_no;
        $routeName = $notifiable instanceof User
            ? CorrespondenceParty::forRole($notifiable->staffRole())?->applicationRouteName()
            : null;

        return [
            'application_id' => $this->application->id,
            'application_no' => $number,
            'message' => __('An email reply on :number was received from :name.', [
                'number' => $number,
                'name' => $this->message->senderName(),
            ]),
            'url' => $routeName !== null
                ? route($routeName, $this->application).'?conversation='.$this->message->conversation->ulid.'#correspondence'
                : null,
        ];
    }
}
