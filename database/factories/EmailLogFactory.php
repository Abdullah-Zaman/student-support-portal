<?php

namespace Database\Factories;

use App\Enums\EmailLogStatus;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailLog>
 */
class EmailLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'application_id' => null,
            'recipient_email' => fake()->unique()->safeEmail(),
            'subject' => fake()->sentence(5),
            'status' => EmailLogStatus::Sent,
            'sent_at' => now(),
        ];
    }

    public function queued(): static
    {
        return $this->state(fn (): array => ['status' => EmailLogStatus::Queued, 'sent_at' => null]);
    }

    public function failed(string $reason = 'Connection refused'): static
    {
        return $this->state(fn (): array => ['status' => EmailLogStatus::Failed, 'failure_reason' => $reason, 'sent_at' => null]);
    }
}
