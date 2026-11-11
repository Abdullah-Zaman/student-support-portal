<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells a student about a new announcement through the bell only; no
 * email is sent. The sender is always the department, never the staff
 * member who posted it.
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
        return ['database'];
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
