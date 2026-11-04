<?php

namespace Database\Factories;

use App\Enums\VerificationStatus;
use App\Models\Student;
use App\Models\StudentVerification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentVerification>
 */
class StudentVerificationFactory extends Factory
{
    protected $model = StudentVerification::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'status' => VerificationStatus::Pending,
            'attempts' => 0,
        ];
    }

    public function needsReview(?string $cardPath = null): static
    {
        return $this->state(fn () => [
            'status' => VerificationStatus::NeedsReview,
            'card_path' => $cardPath,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => VerificationStatus::Rejected,
            'rejection_reason' => 'The registration number on the card does not match the one in your account.',
            'attempts' => 1,
        ]);
    }
}
