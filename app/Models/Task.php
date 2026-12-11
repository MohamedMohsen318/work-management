<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Observers\TaskObserver;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([TaskObserver::class])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'reference', 'title', 'description', 'status', 'priority', 'team_id', 'sprint_id', 'ticket_id',
        'due_date', 'blocked_reason', 'blocked_at', 'carried_over_from_sprint_id', 'carry_over_reason',
        'completed_at', 'created_by', 'points',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => Priority::class,
            'due_date' => 'date',
            'blocked_at' => 'datetime',
            'points' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<Sprint, $this> */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /** @return BelongsTo<Sprint, $this> */
    public function carriedOverFrom(): BelongsTo
    {
        return $this->belongsTo(Sprint::class, 'carried_over_from_sprint_id');
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsToMany<User, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_assignee')->withTimestamps();
    }

    /** @return HasMany<ChecklistItem, $this> */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** @return MorphMany<Link, $this> */
    public function links(): MorphMany
    {
        return $this->morphMany(Link::class, 'linkable');
    }

    /** @return MorphMany<Reminder, $this> */
    public function reminders(): MorphMany
    {
        return $this->morphMany(Reminder::class, 'remindable');
    }

    /** @return MorphMany<ActivityLog, $this> */
    public function activities(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('created_at')->latest('id');
    }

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

    public function isBacklog(): bool
    {
        return $this->sprint_id === null;
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date !== null && $this->due_date->isBefore(now()->startOfDay());
    }

    /** Percentage of completed checklist items (0 when the task has no checklist). Uses loaded relation when available. */
    public function checklistPercent(): int
    {
        $items = $this->relationLoaded('checklistItems') ? $this->checklistItems : $this->checklistItems()->get();

        return $items->isEmpty() ? 0 : (int) round($items->where('is_done', true)->count() / $items->count() * 100);
    }
}
