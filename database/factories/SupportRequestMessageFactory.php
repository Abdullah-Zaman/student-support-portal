<?php

namespace Database\Factories;

use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportRequestMessage>
 */
class SupportRequestMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'support_request_id' => SupportRequest::factory(),
            'sender_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
