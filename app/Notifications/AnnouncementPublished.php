<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Enums\StudentEmailType;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Support\BrandedMailMessage;
use App\Support\Mail\StudentMail;
use App\Support\StudentEmailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a student about a new announcement. The sender is always the
 * department, never the staff member who posted it. The bell row is
 * always kept; the email follows the department's Student emails switch.
 */
class AnnouncementPublished extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public function __construct(public Announcement $announcement) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        if ($notifiable->status === UserStatus::Suspended || ! StudentEmailSettings::allowsEmail($notifiable, StudentEmailType::Announcement)) {
            return ['database'];
        }

        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('New announcement from :sender:', ['sender' => $this->announcement->senderLabel()]))
            ->line('**'.$this->announcement->title.'**')
            ->line($this->announcement->body)
            ->action(__('View announcements'), route('student.announcements.index'));

        return StudentMail::route(BrandedMailMessage::finalize($message, $this->announcement->title), $notifiable);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'announcement_id' => $this->announcement->id,
            'message' => __('New announcement from :sender: :title', [
                'sender' => $this->announcement->senderLabel(),
                'title' => $this->announcement->title,
            ]),
            'url' => route('student.announcements.index'),
        ];
    }
}
