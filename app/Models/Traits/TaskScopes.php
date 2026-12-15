<?php

namespace App\Models\Traits;

use App\Enums\TaskStatus;
use App\Models\Task;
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
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereNotIn('status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value]);
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    /**
     * The work that was open at $moment: created by then and not finished by then. Completed and Cancelled count
     * as finished (TaskStatus::isFinished), the same rule the current counters use through scopeUnfinished().
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeOpenAt(Builder $query, \Carbon\CarbonInterface $moment): Builder
    {
        return $query->whereNotIn('status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value])
            ->where('created_at', '<=', $moment)
            ->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $moment));
    }
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->unfinished()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString());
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
                'today' => $q->whereDate('due_date', now()->toDateString()),
                'week' => $q->whereBetween('due_date', [now()->toDateString(), now()->addDays(7)->toDateString()]),
                default => $q,
            });
    }
}
