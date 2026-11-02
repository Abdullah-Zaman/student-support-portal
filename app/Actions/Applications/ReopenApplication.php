<?php

namespace App\Actions\Applications;

use App\Enums\ApplicationEventType;
use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\ApplicationMessage;
use App\Models\User;
use App\Notifications\ApplicationReopened;
use Illuminate\Support\Facades\DB;

/**
 * Moves a finished application back to Under Review. The old outcome is
 * kept only in the activity log (with the staff-only reason), never in the
 * student-visible timeline, and the correspondence, messages, attachments,
 * priority and forward records are left untouched. Written so a later
 * student-initiated reopen can call it with its own actor and reason.
 */
class ReopenApplication
{
    public function handle(Application $application, User $actor, ?string $reason, ?string $messageToStudent = null): void
    {
        $from = $application->status;
        $messageToStudent = filled($messageToStudent) ? $messageToStudent : null;

        DB::transaction(function () use ($application, $actor, $reason, $messageToStudent, $from) {
            activity()
                ->causedBy($actor)
                ->performedOn($application)
                ->withProperties([
                    'reason' => $reason,
                    'old_status' => $from->value,
                    'old_closed_at' => $application->closed_at?->toIso8601String(),
                    'old_resolved_at' => $application->resolved_at?->toIso8601String(),
                    'old_resolution_note' => $application->resolution_note,
                    'old_rejection_reason' => $application->rejection_reason,
                ])
                ->log('application reopened');

            $application->update([
                'status' => ApplicationStatus::UnderReview,
                'closed_at' => null,
                'resolved_at' => null,
                'resolution_note' => null,
                'rejection_reason' => null,
            ]);

            $application->closedVisibility()->delete();

            ApplicationEvent::create([
                'application_id' => $application->id,
                'user_id' => $actor->id,
                'event_type' => ApplicationEventType::Reopened,
                'from_value' => $from->value,
                'to_value' => ApplicationStatus::UnderReview->value,
                'visible_to_student' => true,
            ]);

            if ($messageToStudent !== null) {
                ApplicationMessage::create([
                    'application_id' => $application->id,
                    'sender_id' => $actor->id,
                    'type' => MessageType::Message,
                    'body' => $messageToStudent,
                ]);
            }
        });

        $application->student->user->notify(new ApplicationReopened($application, $messageToStudent));
    }
}
