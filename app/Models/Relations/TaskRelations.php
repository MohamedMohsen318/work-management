<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Attachment;
use App\Models\ChecklistItem;
use App\Models\Link;
use App\Models\Reminder;
use App\Models\Sprint;
use App\Models\TaskActivity;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Timeline;
use App\Support\TimelineEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

trait TaskRelations
{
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

    /** @return HasMany<TaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->oldest();
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return array{count: int, bytes: int} the files on the task and on its comments: one budget */
    public function attachmentUsage(): array
    {
        $rows = Attachment::query()
            ->where(function ($query): void {
                $query->where('task_id', $this->getKey())
                    ->orWhereIn('task_comment_id', TaskComment::query()->where('task_id', $this->getKey())->select('id'));
            })
            ->toBase()
            ->selectRaw('count(*) as files, coalesce(sum(size), 0) as bytes')
            ->first();

        return ['count' => (int) ($rows->files ?? 0), 'bytes' => (int) ($rows->bytes ?? 0)];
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

    /** @return HasMany<TaskActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class)->latest('created_at')->latest('id');
    }

    /**
     * The timeline: activity rows and comments merged at read time (paper 2.6.1), newest first.
     *
     * @return Collection<int, TimelineEntry>
     */
    public function timeline(int $limit = 15): Collection
    {
        return app(Timeline::class)->forTask($this, $limit);
    }
}
