<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommentVisibility;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TicketComment> */
class TicketCommentFactory extends Factory
{
    protected $model = TicketComment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'author_id' => User::factory(),
            'body' => fake()->sentence(12),
            'visibility' => CommentVisibility::Internal,
        ];
    }

    public function customer(): static
    {
        return $this->state(fn (): array => ['visibility' => CommentVisibility::Customer]);
    }
}
