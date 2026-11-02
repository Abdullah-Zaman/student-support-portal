<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Enums\CorrespondenceParty;
use App\Models\Application;
use App\Models\User;
use App\Support\BrandedMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A student reopened their own finished application. The Admin Officer
 * gets a database notification and an email; an HOD or Dean it had been
 * forwarded to gets the database notification only (the party says which one).
 */
class StudentReopenedApplication extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public function __construct(
        public Application $application,
        public ?string $body = null,
        public ?CorrespondenceParty $reviewerParty = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->reviewerParty !== null ? ['database'] : ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($this->message());

        if ($this->body !== null) {
            $message->line(__('Message from the student: :body', ['body' => $this->body]));
        }

        $message->action(__('View application'), $this->url());

        return BrandedMailMessage::finalize($message, __('Application reopened by the student'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'application_no' => $this->application->application_no,
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    private function message(): string
    {
        return __(':name reopened :number.', [
            'name' => $this->application->student->user->name,
            'number' => $this->application->application_no,
        ]);
    }

    private function url(): string
    {
        return route($this->reviewerParty?->applicationRouteName() ?? 'admin.applications.show', $this->application);
    }
}
