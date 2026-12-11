<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ChecklistItem;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ChecklistItem> */
class ChecklistItemFactory extends Factory
{
    protected $model = ChecklistItem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['task_id' => Task::factory(), 'title' => ucfirst(fake()->sentence(5)), 'is_done' => false, 'position' => 0];
    }

    public function done(): static
    {
        return $this->state(fn (): array => ['is_done' => true, 'completed_at' => now()]);
    }
}
