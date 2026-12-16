<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ticket> */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reference' => 'TKT-'.fake()->unique()->numberBetween(2000, 999999),
            'title' => ucfirst(fake()->unique()->sentence(6, true)),
            'description' => fake()->paragraph(3),
            // A ticket made while somebody is signed in belongs to that person's team, which is what the visibility
            // rule (Ticket::visibleTo) expects from a test that signs in and then looks at "its" tickets.
            'team_id' => fn () => auth()->user()?->team_id ?? Team::factory(),
            'category' => fake()->randomElement(TicketCategory::cases()),
            'priority' => fake()->randomElement(Priority::cases()),
            'status' => TicketStatus::Open,
            'needs_tech' => fake()->boolean(40),
            'due_date' => now()->addDays(fake()->numberBetween(1, 10)),
            'created_by' => User::factory(),
        ];
    }

    public function status(TicketStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }

    public function priority(Priority $priority): static
    {
        return $this->state(fn (): array => ['priority' => $priority]);
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => [
            'status' => TicketStatus::Resolved,
            'resolution_result' => ResolutionResult::Fixed,
            'resolution_summary' => fake()->sentence(14),
            'resolved_at' => now(),
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => ['due_date' => now()->subDays(2), 'status' => TicketStatus::InProgress]);
    }
}
