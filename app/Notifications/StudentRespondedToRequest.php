<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Admin Officers get a database notification only — no email — when a
 * student responds to an open request on an application in their
 * own department.
 */
class StudentRespondedToRequest extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public function __construct(public Application $application) {}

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
        return [
            'application_id' => $this->application->id,
            'application_no' => $this->application->application_no,
            'message' => __(':name responded on :number.', [
                'number' => $this->application->application_no,
                'name' => $this->application->student->user->name,
            ]),
            'url' => route('admin.applications.show', $this->application),
        ];
    }
}
