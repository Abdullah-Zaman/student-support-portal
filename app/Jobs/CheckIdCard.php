<?php

namespace App\Jobs;

use App\Enums\VerificationStatus;
use App\Models\StudentVerification;
use App\Support\Verification\CardVerifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Reads an uploaded ID card and records the result. Reading can take up
 * to the reader's 30-second budget, so it runs here and not in the web
 * request. If the job dies, the card goes to staff review instead of
 * staying "checking" forever.
 */
class CheckIdCard implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public int $verificationId) {}

    public function handle(CardVerifier $verifier): void
    {
        $verification = StudentVerification::query()->find($this->verificationId);

        if ($verification !== null) {
            $verifier->check($verification);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $verification = StudentVerification::query()->find($this->verificationId);

        if ($verification?->status === VerificationStatus::Checking) {
            $verification->update(['status' => VerificationStatus::NeedsReview]);
            $verification->notifyAdminOfficers();
        }
    }
}
