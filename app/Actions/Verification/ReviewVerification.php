<?php

namespace App\Actions\Verification;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Models\User;
use App\Notifications\StudentVerificationReviewed;
use Illuminate\Support\Facades\Gate;

/**
 * Staff decisions on a student's ID card. Each one is checked against the
 * policy, recorded in the activity log and sent to the student (database
 * notification and email).
 */
class ReviewVerification
{
    public function approve(StudentVerification $verification, User $reviewer): StudentVerification
    {
        Gate::forUser($reviewer)->authorize('review', $verification);

        $verification->deleteCardFile();
        $this->record($verification, $reviewer, VerificationStatus::Approved, VerificationMethod::Manual);

        $this->finish($verification, $reviewer, 'id card approved', StudentVerificationReviewed::APPROVED);

        return $verification;
    }

    public function reject(StudentVerification $verification, User $reviewer, string $reason): StudentVerification
    {
        Gate::forUser($reviewer)->authorize('review', $verification);

        $verification->attempts = 0;
        $verification->rejection_reason = $reason;
        $this->record($verification, $reviewer, VerificationStatus::Rejected, VerificationMethod::Manual);

        $this->finish($verification, $reviewer, 'id card rejected', StudentVerificationReviewed::REJECTED, $reason);

        return $verification;
    }

    /**
     * For a lost or unreadable card: the student is verified without one,
     * and the reason is kept.
     */
    public function verifyWithoutCard(Student $student, User $reviewer, string $reason): StudentVerification
    {
        $verification = StudentVerification::query()->firstOrCreate(['student_id' => $student->id]);

        Gate::forUser($reviewer)->authorize('review', $verification);

        $verification->deleteCardFile();
        $verification->review_note = $reason;
        $this->record($verification, $reviewer, VerificationStatus::Approved, VerificationMethod::ManualWithoutCard);

        $this->finish($verification, $reviewer, 'id card verified without card', StudentVerificationReviewed::APPROVED_WITHOUT_CARD, $reason);

        return $verification;
    }

    private function record(StudentVerification $verification, User $reviewer, VerificationStatus $status, VerificationMethod $method): void
    {
        if ($status === VerificationStatus::Approved) {
            $verification->rejection_reason = null;
        }

        $verification->fill([
            'status' => $status,
            'method' => $method,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ])->save();
    }

    private function finish(StudentVerification $verification, User $reviewer, string $logName, string $outcome, ?string $reason = null): void
    {
        activity()
            ->causedBy($reviewer)
            ->performedOn($verification)
            ->withProperties(array_filter([
                'student_id' => $verification->student_id,
                'status' => $verification->status->value,
                'method' => $verification->method?->value,
                'reason' => $reason,
            ]))
            ->log($logName);

        $verification->student->user->notify(new StudentVerificationReviewed($outcome, $reason));
    }
}
