<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Enums\StudentEmailType;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\User;
use App\Support\Mail\StudentMail;
use App\Support\StudentEmailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Shared shape for every notification sent to a student about their own
 * application: a database row and a branded, queued email — unless the
 * student's account has been suspended, in which case only the database
 * row is kept (no mail is ever sent to a suspended account). The mail is
 * also skipped when the department switched off all student emails or
 * this kind of email, or when the student's emails were stopped.
 */
abstract class ApplicationStudentNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public function __construct(public Application $application) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        if ($notifiable->status === UserStatus::Suspended || ! StudentEmailSettings::allowsEmail($notifiable, $this->emailType())) {
            return ['database'];
        }

        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->markdown('notifications::email', [
                'firstName' => Str::of($notifiable->name)->squish()->title()->before(' ')->toString(),
                'statusLabel' => $this->statusLabel(),
                'statusTone' => $this->statusTone(),
                'applicationNo' => $this->application->application_no,
                'applicationSubject' => $this->application->subject,
                'adminMessage' => $this->adminMessage(),
            ])
            ->action(__('View Application'), route('student.applications.show', $this->application));

        foreach ($this->extraLines() as $line) {
            $message->line($line);
        }

        return StudentMail::route(
            $message->subject(__('Application :number — :status', ['number' => $this->application->application_no, 'status' => $this->statusLabel()])),
            $notifiable,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'application_no' => $this->application->application_no,
            'message' => $this->message(),
            'admin_message' => $this->adminMessage(),
            'url' => route('student.applications.show', $this->application),
        ];
    }

    abstract public function emailType(): StudentEmailType;

    /**
     * The status name shown in the subject and in the badge of the mail.
     */
    abstract protected function statusLabel(): string;

    /**
     * The badge colour: gray, amber, blue, green, red or purple.
     */
    protected function statusTone(): string
    {
        return 'gray';
    }

    abstract protected function message(): string;

    /**
     * Extra mail-only lines (e.g. a resolution note) appended after the
     * main message — never shown for the database/bell version, since
     * that's meant to stay a short one-liner.
     *
     * @return array<int, string>
     */
    protected function extraLines(): array
    {
        return [];
    }

    /**
     * The Admin Office's own words (a message or an info/document
     * request), shown in a highlighted box above the button in the mail
     * and under the one-liner in the notification list.
     */
    protected function adminMessage(): ?string
    {
        return null;
    }
}
