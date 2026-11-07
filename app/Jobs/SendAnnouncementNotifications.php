<?php

namespace App\Jobs;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AnnouncementPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Notifies the active students of an announcement's department in
 * chunks, so posting stays fast however many students there are. An
 * announcement deleted or deactivated before the job runs notifies nobody.
 */
class SendAnnouncementNotifications implements ShouldQueue
{
    use Queueable;

    private const CHUNK_SIZE = 200;

    public function __construct(public int $announcementId) {}

    public function handle(): void
    {
        $announcement = Announcement::query()->with('department')->find($this->announcementId);

        if ($announcement === null || ! $announcement->is_active) {
            return;
        }

        User::query()
            ->where('department_id', $announcement->department_id)
            ->where('status', UserStatus::Active)
            ->role(RoleName::Student->value)
            ->with('student')
            ->chunkById(self::CHUNK_SIZE, function (Collection $students) use ($announcement): void {
                Notification::send($students, new AnnouncementPublished($announcement));
            });
    }
}
