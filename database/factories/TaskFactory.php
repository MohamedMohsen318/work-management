<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reference' => 'TSK-'.fake()->unique()->numberBetween(2000, 999999),
            'title' => ucfirst(fake()->unique()->sentence(5, true)),
            'description' => fake()->paragraph(2),
            'status' => TaskStatus::ToDo,
            'priority' => fake()->randomElement(Priority::cases()),
            'team_id' => Team::factory(),
            'sprint_id' => null,
            'due_date' => now()->addDays(fake()->numberBetween(1, 14))->toDateString(),
            'created_by' => User::factory(),
        ];
    }

    /** Put the task in a sprint of the same team. */
    public function inSprint(?Sprint $sprint = null): static
    {
        return $this->state(function (array $attributes) use ($sprint): array {
            $sprint ??= Sprint::factory()->create();

            return ['sprint_id' => $sprint->id, 'team_id' => $sprint->team_id];
        });
    }

    public function status(TaskStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }

    public function blocked(string $reason = 'Waiting for another team'): static
    {
        return $this->state(fn (): array => ['status' => TaskStatus::Blocked, 'blocked_reason' => $reason]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => ['due_date' => now()->subDays(3)->toDateString(), 'status' => TaskStatus::InProgress]);
    }
}
