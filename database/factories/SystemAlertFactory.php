<?php

namespace Database\Factories;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SystemAlert>
 */
class SystemAlertFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = AlertType::ServerError;

        return [
            'type' => $type,
            'fingerprint' => sha1($type->value.'|'.fake()->unique()->uuid()),
            'severity' => AlertSeverity::Warning,
            'summary' => 'Something needs attention.',
            'occurrences' => 1,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }

    public function critical(): static
    {
        return $this->state(['severity' => AlertSeverity::Critical]);
    }

    public function resolved(): static
    {
        return $this->state(['resolved_at' => now(), 'resolution' => 'auto']);
    }
}
