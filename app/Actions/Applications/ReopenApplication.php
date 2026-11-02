<?php

namespace App\Actions\Applications;

use App\Enums\ApplicationEventType;
use App\Enums\ApplicationStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\MessageType;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\ApplicationMessage;
use App\Models\User;
use App\Notifications\ApplicationReopened;
use App\Notifications\StudentReopenedApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Moves a finished application back to Under Review. The old outcome is
 * kept only in the activity log (with the staff-only reason), never in the
 * student-visible timeline, and the correspondence, messages, attachments,
 * priority and forward records are left untouched. When the student is
 * the actor, their optional message is saved from them and the Admin
 * Office (and any HOD/Dean it was forwarded to) is told instead of them.
 */
class ReopenApplication
{
    public function handle(Application $application, User $actor, ?string $reason, ?string $messageToStudent = null): void
    {
        $from = $application->status;
        $byStudent = $actor->id === $application->student->user_id;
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
                'reopen_until' => null,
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

        if ($byStudent) {
            $this->notifyStaff($application, $messageToStudent);

            return;
        }

        $application->student->user->notify(new ApplicationReopened($application, $messageToStudent));
    }

    private function notifyStaff(Application $application, ?string $message): void
    {
        Notification::send(
            User::adminOfficersInDepartment($application->department_id),
            new StudentReopenedApplication($application, $message),
        );

        $application->correspondence()
            ->whereIn('to_party', [CorrespondenceParty::Hod, CorrespondenceParty::Dean])
            ->pluck('to_party')
            ->unique()
            ->each(function (CorrespondenceParty $party) use ($application, $message) {
                $reviewer = $party === CorrespondenceParty::Hod
                    ? User::activeHodForDepartment($application->department_id)
                    : User::activeDeanForFaculty($application->department?->faculty_id);

                $reviewer?->notify(new StudentReopenedApplication($application, $message, $party));
            });
    }
}
