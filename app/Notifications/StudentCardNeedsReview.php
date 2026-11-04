<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Models\StudentVerification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Admin Officers get a database notification only when a student's ID
 * card could not be verified automatically and needs a person to look.
 */
class StudentCardNeedsReview extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public function __construct(public StudentVerification $verification) {}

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
            'verification_id' => $this->verification->id,
            'message' => __(':name needs ID card verification', [
                'name' => $this->verification->student->user->name,
            ]),
            'url' => route('admin.verifications.index', ['status' => 'needs_review']),
        ];
    }
}
