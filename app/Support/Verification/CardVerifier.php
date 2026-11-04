<?php

namespace App\Support\Verification;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Support\OnboardingRequirements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Automatic ID card check: stores the uploaded card, reads it, compares it
 * with the student's account and records the outcome. An approved card is
 * deleted straight away; only the verification record is kept.
 */
class CardVerifier
{
    public function __construct(
        private readonly CardTextReader $reader,
        private readonly CardMatcher $matcher,
    ) {}

    public function submit(Student $student, UploadedFile|TemporaryUploadedFile $file): StudentVerification
    {
        $verification = StudentVerification::query()->firstOrCreate(['student_id' => $student->id]);

        if (! $verification->acceptsUpload()) {
            return $verification;
        }

        $storedPath = $file->store('id-cards', 'local');

        if ($storedPath === false) {
            throw new RuntimeException('The ID card could not be stored.');
        }

        $previousPath = $verification->card_path;
        $verification->card_path = $storedPath;

        if ($previousPath !== null) {
            Storage::disk('local')->delete($previousPath);
        }

        $checkName = OnboardingRequirements::checksName();
        $checkRoll = OnboardingRequirements::checksRegistrationNo();

        $verification->attempts++;
        $verification->reviewed_by = null;
        $verification->reviewed_at = null;
        $verification->review_note = null;
        $verification->method = null;

        if (! $checkName && ! $checkRoll) {
            $this->approve($verification);

            return $this->finish($verification, $student);
        }

        $text = $this->reader->read(Storage::disk('local')->path($storedPath));

        if ($text === null || trim($text) === '') {
            $verification->fill([
                'status' => VerificationStatus::NeedsReview,
                'extracted_name' => null,
                'extracted_registration_no' => null,
                'name_matched' => null,
                'roll_matched' => null,
                'rejection_reason' => null,
            ]);

            return $this->finish($verification, $student);
        }

        $match = $this->matcher->match($text, $student->user->name, $student->registration_no);

        $verification->fill([
            'extracted_name' => $match->extractedName,
            'extracted_registration_no' => $match->extractedRegistrationNo,
            'name_matched' => $checkName ? $match->nameMatched : null,
            'roll_matched' => $checkRoll ? $match->rollMatched : null,
        ]);

        $mismatches = [];

        if ($checkRoll && ! $match->rollMatched) {
            $mismatches[] = __('The registration number on the card does not match the one in your account.');
        }

        if ($checkName && ! $match->nameMatched) {
            $mismatches[] = __('The name on the card does not match the name in your account.');
        }

        if ($mismatches === []) {
            $this->approve($verification);

            return $this->finish($verification, $student);
        }

        $verification->rejection_reason = implode(' ', $mismatches);
        $verification->status = $verification->attempts >= StudentVerification::MAX_AUTOMATIC_ATTEMPTS
            ? VerificationStatus::NeedsReview
            : VerificationStatus::Rejected;

        return $this->finish($verification, $student);
    }

    private function approve(StudentVerification $verification): void
    {
        $verification->deleteCardFile();
        $verification->fill([
            'status' => VerificationStatus::Approved,
            'method' => VerificationMethod::Automatic,
            'rejection_reason' => null,
            'reviewed_at' => now(),
        ]);
    }

    private function finish(StudentVerification $verification, Student $student): StudentVerification
    {
        $verification->save();

        activity()
            ->causedBy($student->user)
            ->performedOn($verification)
            ->withProperties([
                'status' => $verification->status->value,
                'attempts' => $verification->attempts,
                'name_matched' => $verification->name_matched,
                'roll_matched' => $verification->roll_matched,
            ])
            ->log('id card uploaded');

        return $verification;
    }
}
