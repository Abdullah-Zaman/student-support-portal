<?php

namespace App\Support\Verification;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Jobs\CheckIdCard;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Support\OnboardingRequirements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Automatic ID card check. submit() stores the uploaded card, marks it
 * "checking" and queues CheckIdCard, because reading a card can take a
 * couple of minutes. check() (run by that job) reads the card, compares
 * it with the student's account and records the outcome. An approved card
 * is deleted straight away; only the verification record is kept.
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

        if ($previousPath !== null) {
            Storage::disk('local')->delete($previousPath);
        }

        $verification->fill([
            'card_path' => $storedPath,
            'status' => VerificationStatus::Checking,
            'attempts' => min($verification->attempts + 1, StudentVerification::MAX_ATTEMPTS),
            'extracted_name' => null,
            'extracted_registration_no' => null,
            'name_matched' => null,
            'roll_matched' => null,
            'rejection_reason' => null,
            'review_note' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'method' => null,
        ])->save();

        CheckIdCard::dispatch($verification->id);

        return $verification;
    }

    /**
     * Reads the card of a verification that is "checking" and records the
     * result. Does nothing when staff have already decided in the meantime.
     */
    public function check(StudentVerification $verification): StudentVerification
    {
        if ($verification->status !== VerificationStatus::Checking || $verification->card_path === null) {
            return $verification;
        }

        $student = $verification->student;
        $checkName = OnboardingRequirements::checksName();
        $checkRoll = OnboardingRequirements::checksRegistrationNo();

        if (! $checkName && ! $checkRoll) {
            $this->approve($verification);

            return $this->finish($verification, $student);
        }

        $isEnough = function (string $text) use ($student, $checkName, $checkRoll): bool {
            $match = $this->matcher->match($text, $student->user->name, $student->registration_no);

            return (! $checkName || $match->nameMatched) && (! $checkRoll || $match->rollMatched);
        };

        $text = $this->reader->read(Storage::disk('local')->path($verification->card_path), $isEnough);

        if ($text === null || trim($text) === '') {
            $this->fail($verification, __('We could not read your card. Please upload a clearer photo of the front of the card.'));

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

        $this->fail($verification, implode(' ', $mismatches));

        return $this->finish($verification, $student);
    }

    /**
     * A failed automatic check. Attempts 1 and 2 tell the student why and
     * let them upload again; the last attempt sends the card to staff.
     */
    private function fail(StudentVerification $verification, string $reason): void
    {
        if ($verification->attempts >= StudentVerification::MAX_ATTEMPTS) {
            $verification->fill([
                'status' => VerificationStatus::NeedsReview,
                'rejection_reason' => null,
            ]);

            return;
        }

        $verification->fill([
            'status' => VerificationStatus::Rejected,
            'rejection_reason' => $reason,
        ]);
    }

    private function approve(StudentVerification $verification): void
    {
        $verification->fill([
            'status' => VerificationStatus::Approved,
            'method' => VerificationMethod::Automatic,
            'rejection_reason' => null,
            'reviewed_at' => now(),
        ]);
    }

    private function finish(StudentVerification $verification, Student $student): StudentVerification
    {
        // Staff may have approved or rejected the card while it was being read.
        $current = StudentVerification::query()->whereKey($verification->id)->first(['id', 'status'])?->status;

        if ($current !== VerificationStatus::Checking) {
            return $verification->refresh();
        }

        if ($verification->status === VerificationStatus::Approved) {
            $verification->deleteCardFile();
        }

        $verification->save();

        if ($verification->status === VerificationStatus::NeedsReview) {
            $verification->notifyAdminOfficers();
        }

        activity()
            ->causedBy($student->user)
            ->performedOn($verification)
            ->withProperties([
                'status' => $verification->status->value,
                'attempts' => $verification->attempts,
                'name_matched' => $verification->name_matched,
                'roll_matched' => $verification->roll_matched,
            ])
            ->log('id card checked');

        return $verification;
    }
}
