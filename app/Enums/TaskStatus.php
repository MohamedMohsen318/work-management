<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The one vocabulary of task statuses. Every status is in exactly one of three groups:
 *
 *  - a draft: an idea that is not committed work yet (Draft);
 *  - finished: done with (finished());
 *  - counts as open: committed work that is still to do (countsAsOpen()).
 *
 * Counters, the overdue rule, the escalation job and the insight cards all read these lists, so a draft is
 * never "open" in one place and "not open" in another.
 */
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

    /**
     * Work that is done with.
     *
     * @return list<self>
     */
    public static function finished(): array
    {
        return [self::Completed, self::Cancelled];
    }

    /**
     * Committed work that is still to do: not a draft and not finished. This is the list every "open" counter,
     * the overdue rule and the escalation job use.
     *
     * @return list<self>
     */
    public static function countsAsOpen(): array
    {
        return [self::ToDo, self::InProgress, self::ReadyForReview, self::Blocked];
    }

    /**
     * The raw values of some statuses, for a query (whereIn / whereNotIn).
     *
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function valuesOf(array $statuses): array
    {
        return array_map(static fn (self $status): string => $status->value, $statuses);
    }

    public function isFinished(): bool
    {
        return in_array($this, self::finished(), true);
    }

    /**
     * Same verdict as countsAsOpen(): a draft is NOT open. Kept under this name for the callers outside the tasks
     * area (SprintService, ReportService); new code should say countsAsOpen() or isFinished().
     */
    public function isOpen(): bool
    {
        return in_array($this, self::countsAsOpen(), true);
    }

    public function isBlocked(): bool
    {
        return $this === self::Blocked;
    }

    /** A task is "stalled" when it is blocked AND sits inside a sprint. A blocked task in the backlog is just blocked. */
    public function isStalled(?int $sprintId): bool
    {
        return $this->isBlocked() && $sprintId !== null;
    }

    /**
     * The status machine, same pattern as TicketStatus. A draft can only be published (To Do) or cancelled and nothing
     * ever moves back into Draft. Completed / Cancelled are reachable from every open status; finished tasks can be reopened.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        $open = self::countsAsOpen();

        $targets = match ($this) {
            self::Draft => [self::ToDo, self::Cancelled],
            self::ToDo, self::InProgress, self::ReadyForReview, self::Blocked => [...$open, ...self::finished()],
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
