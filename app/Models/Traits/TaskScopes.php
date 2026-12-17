<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\TaskStatus;
use App\Models\Task;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/** The queries every task list is built from: the backlog, the open work, the late work and the filter bar. */
trait TaskScopes
{
    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeBacklog(Builder $query): Builder
    {
        return $query->whereNull('sprint_id');
    }

    /**
     * Everything that is not finished (TaskStatus::finished()). Drafts are IN: they are unfinished tasks, and the backlog
     * page lists them. A counter of open work wants countsAsOpen() instead.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereNotIn('status', TaskStatus::valuesOf(TaskStatus::finished()));
    }

    /**
     * Committed work that is still to do (TaskStatus::countsAsOpen()): no drafts, nothing finished. The one scope
     * behind every "open" number.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeCountsAsOpen(Builder $query): Builder
    {
        return $query->whereIn('status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()));
    }

    /**
     * Blocked tasks that sit inside a sprint. SQL form of TaskStatus::isStalled() / Task::isStalled().
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeStalled(Builder $query): Builder
    {
        return $query->where('status', TaskStatus::Blocked->value)->whereNotNull('sprint_id');
    }

    /**
     * The work that was open at $moment: created by then, not finished by then, and committed work today (so no draft).
     * A task that is Completed or Cancelled now is treated as not open, the same rule the current counters use.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeOpenAt(Builder $query, CarbonInterface $moment): Builder
    {
        return $query->countsAsOpen()
            ->where('created_at', '<=', $moment)
            ->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $moment));
    }

    /**
     * Has a due date that falls on a day before the day of $moment. Compared by calendar day (Task::dueDay()), so a
     * time of day on the due date never changes the answer.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeDueBefore(Builder $query, CarbonInterface $moment): Builder
    {
        return $query->whereNotNull('due_date')->where('due_date', '<', Task::dueDay($moment));
    }

    /**
     * Late work: open work (never a draft, never finished) whose due day is before today. PHP twin: Task::isOverdue().
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->countsAsOpen()->dueBefore(now());
    }

    /**
     * @param  Builder<Task>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Task>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, fn (Builder $q, string $t) => $q->where(fn (Builder $i) => $i->where('reference', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")->orWhere('description', 'like', "%{$t}%")))
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['priority'] ?? null, fn (Builder $q, $v) => $q->where('priority', $v))
            ->when($filters['team_id'] ?? null, fn (Builder $q, $v) => $q->where('team_id', $v))
            ->when($filters['sprint'] ?? null, fn (Builder $q, $v) => $v === 'backlog' ? $q->whereNull('sprint_id') : $q->where('sprint_id', $v))
            ->when($filters['assignee_ids'] ?? null, fn (Builder $q, array $ids) => $q->whereHas('assignees', fn (Builder $a) => $a->whereIn('users.id', $ids)))
            ->when($filters['due'] ?? null, fn (Builder $q, $v) => match ($v) {
                'overdue' => $q->overdue(),
                'today' => $q->whereDate('due_date', Task::dueDay()),
                'week' => $q->whereDate('due_date', '>=', Task::dueDay())->whereDate('due_date', '<=', Task::dueDay(now()->addDays(7))),
                default => $q,
            });
    }
}
