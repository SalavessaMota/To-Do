<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    /**
     * Estado por omissão: tarefa de hoje (em UTC), com hora, por concluir.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Hora de início entre as 08:00 e as 19:00, com fim 30 a 120 minutos depois
        $start = fake()->numberBetween(8 * 60, 19 * 60);
        $end = $start + fake()->randomElement([30, 45, 60, 90, 120]);

        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'notes' => fake()->optional()->paragraph(),
            'due_date' => now()->toDateString(),
            'start_time' => sprintf('%02d:%02d', intdiv($start, 60), $start % 60),
            'end_time' => sprintf('%02d:%02d', intdiv($end, 60), $end % 60),
            'priority' => fake()->randomElement(Task::PRIORITIES),
            'completed' => false,
        ];
    }

    public function dueOn(string $date): static
    {
        return $this->state(fn () => ['due_date' => $date]);
    }

    /**
     * Tarefa de hoje. Este estado, overdue() e future() aceitam o "hoje" do utilizador (Y-m-d);
     * sem ele, usam a data em UTC.
     */
    public function today(?string $today = null): static
    {
        return $this->dueOn($today ?? now()->toDateString());
    }

    public function overdue(?string $today = null): static
    {
        return $this->state(fn () => [
            'due_date' => Carbon::parse($today ?? now()->toDateString())
                ->subDays(fake()->numberBetween(1, 10))
                ->toDateString(),
            'completed' => false,
        ]);
    }

    public function future(?string $today = null): static
    {
        return $this->state(fn () => [
            'due_date' => Carbon::parse($today ?? now()->toDateString())
                ->addDays(fake()->numberBetween(1, 10))
                ->toDateString(),
        ]);
    }

    public function withoutDate(): static
    {
        return $this->state(fn () => ['due_date' => null, 'start_time' => null, 'end_time' => null]);
    }

    public function allDay(): static
    {
        return $this->state(fn () => ['start_time' => null, 'end_time' => null]);
    }

    public function completed(): static
    {
        return $this->state(fn () => ['completed' => true]);
    }
}
