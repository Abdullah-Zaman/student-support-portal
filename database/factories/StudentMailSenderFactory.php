<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentMailSender>
 */
class StudentMailSenderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'google_email' => fake()->unique()->userName().'@gmail.com',
            'access_token' => 'ya29.'.fake()->sha256(),
            'refresh_token' => '1//'.fake()->sha256(),
            'token_expires_at' => now()->addHour(),
            'scopes' => GoogleAccount::GMAIL_SEND_SCOPE,
            'needs_reconnect' => false,
            'is_active' => true,
            'daily_limit' => StudentMailSender::DEFAULT_DAILY_LIMIT,
            'sent_today' => 0,
            'sent_on' => null,
            'connected_at' => now(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function needsReconnect(): static
    {
        return $this->state(fn () => ['needs_reconnect' => true]);
    }

    public function sentToday(int $count): static
    {
        return $this->state(fn () => ['sent_today' => $count, 'sent_on' => now()->toDateString()]);
    }
}
