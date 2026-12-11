<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SprintStatus;
use App\Models\Sprint;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Sprint> */
class SprintFactory extends Factory
{
    protected $model = Sprint::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $start = now()->startOfWeek();

        return [
            'name' => 'Sprint '.fake()->unique()->numberBetween(1, 9999),
            'team_id' => Team::factory(),
            'goal' => fake()->sentence(12),
            'status' => SprintStatus::Planned,
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays(13)->toDateString(),
            'created_by' => User::factory(),
        ];
    }

    public function status(SprintStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }

    public function active(): static
    {
        return $this->status(SprintStatus::Active);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => SprintStatus::Completed,
            'start_date' => now()->subDays(28)->toDateString(),
            'end_date' => now()->subDays(15)->toDateString(),
            'completed_at' => now()->subDays(14),
        ]);
    }
}
