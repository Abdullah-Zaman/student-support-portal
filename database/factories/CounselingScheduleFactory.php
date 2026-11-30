<?php

namespace Database\Factories;

use App\Models\CounselingSchedule;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CounselingSchedule>
 */
class CounselingScheduleFactory extends Factory
{
    protected $model = CounselingSchedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $hour = fake()->numberBetween(8, 15);

        return [
            'department_id' => Department::factory(),
            'teacher_name' => fake()->name(),
            'day' => fake()->numberBetween(1, 5),
            'starts_at' => sprintf('%02d:00', $hour),
            'ends_at' => sprintf('%02d:00', $hour + 1),
            'location' => fake()->optional(0.7)->randomElement(['Room 101', 'Room 203', 'Lab A', 'Office 5']),
            'created_by' => User::factory(),
        ];
    }
}
