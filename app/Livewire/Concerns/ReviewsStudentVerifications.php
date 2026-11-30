<?php

namespace App\Livewire\Concerns;

use App\Actions\Verification\ReviewVerification;
use App\Models\Student;
use App\Models\StudentVerification;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;

/**
 * The Approve, Reject and "Verify without card" actions shared by the
 * verification review list and the student's staff profile page. The
 * action first picks a student, then a modal confirms it (with a reason
 * where one is needed).
 */
trait ReviewsStudentVerifications
{
    public ?string $verificationStudentId = null;

    public string $verificationAction = '';

    public string $verificationReason = '';

    public function startVerificationAction(string $action, string $studentId): void
    {
        abort_unless(in_array($action, ['approve', 'reject', 'without_card'], true), 422);

        $student = $this->reviewableStudent($studentId);
        $verification = StudentVerification::query()->where('student_id', $student->id)->first();

        $this->authorize('review', $verification ?? new StudentVerification(['student_id' => $student->id]));

        $this->verificationStudentId = $student->ulid;
        $this->verificationAction = $action;
        $this->verificationReason = '';
        $this->resetErrorBag('verificationReason');

        $this->modal('verification-action')->show();
    }

    public function confirmVerificationAction(ReviewVerification $review): void
    {
        abort_if($this->verificationStudentId === null, 422);

        $student = $this->reviewableStudent($this->verificationStudentId);
        $reviewer = Auth::user();

        if ($this->verificationAction !== 'approve') {
            $this->validate([
                'verificationReason' => ['required', 'string', 'max:500'],
            ], [
                'verificationReason.required' => __('Enter a reason.'),
            ]);
        }

        $verification = StudentVerification::query()->where('student_id', $student->id)->first();

        match ($this->verificationAction) {
            'approve' => $review->approve($verification ?? abort(404), $reviewer),
            'reject' => $review->reject($verification ?? abort(404), $reviewer, trim($this->verificationReason)),
            default => $review->verifyWithoutCard($student, $reviewer, trim($this->verificationReason)),
        };

        $this->js("document.querySelector('dialog[data-modal=\"verification-action\"]')?.close()");
        $this->dispatch('modal-close', name: 'verification-action');
        Flux::toast(variant: 'success', text: __('Verification updated.'));

        $this->reset(['verificationStudentId', 'verificationAction', 'verificationReason']);
        $this->verificationReviewed();
    }

    /**
     * Called after a decision so the component can refresh what it shows.
     */
    protected function verificationReviewed(): void {}

    private function reviewableStudent(string $studentId): Student
    {
        return Student::query()->with('user')->where('ulid', $studentId)->firstOrFail();
    }
}
