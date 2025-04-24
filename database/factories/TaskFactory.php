<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startTime = fake()->time('H:i');
        $endTime = fake()->time('H:i');
        $priorityOptions = ['low', 'medium', 'high'];

        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'notes' => fake()->optional()->paragraph(),
            'due_date' => fake()->optional()->date(),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'priority' => fake()->randomElement($priorityOptions),
            'completed' => fake()->boolean(50),
        ];
    }
}
