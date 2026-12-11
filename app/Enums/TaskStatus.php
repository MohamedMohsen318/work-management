<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TaskStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case ToDo = 'to_do';
    case InProgress = 'in_progress';
    case ReadyForReview = 'ready_for_review';
    case Blocked = 'blocked';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public static function langKey(): string
    {
        return 'task_status';
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }

    public function isOpen(): bool
    {
        return ! $this->isFinished();
    }

    /**
     * The status machine, same pattern as TicketStatus. A draft can only be published (To Do) or cancelled and nothing
     * ever moves back into Draft. Completed / Cancelled are reachable from every open status; finished tasks can be reopened.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        $open = [self::ToDo, self::InProgress, self::ReadyForReview, self::Blocked];

        $targets = match ($this) {
            self::Draft => [self::ToDo, self::Cancelled],
            self::ToDo, self::InProgress, self::ReadyForReview, self::Blocked => [...$open, self::Completed, self::Cancelled],
            self::Completed => [self::ToDo, self::InProgress, self::ReadyForReview],
            self::Cancelled => [self::ToDo],
        };

        return array_values(array_filter($targets, fn (self $status): bool => $status !== $this));
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
