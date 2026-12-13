<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Models\Traits\TicketVisibility;
use App\Observers\TicketObserver;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([TicketObserver::class])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, SoftDeletes, TicketVisibility;

    /** @var list<string> */
    protected $fillable = [
        'reference', 'title', 'description', 'context', 'team_id', 'category_id', 'priority',
        'status', 'needs_tech', 'due_date', 'created_by', 'resolution_result',
        'resolution_summary', 'resolved_at', 'resolved_by', 'customer',
    ];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'status' => TicketStatus::class,
            'resolution_result' => ResolutionResult::class,
            'context' => 'array',
            'needs_tech' => 'boolean',
            'due_date' => 'datetime',
            'resolved_at' => 'datetime',
            'share_expires_at' => 'datetime',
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

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    /** @return BelongsToMany<User, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_assignee')->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_follower')->withTimestamps();
    }

    /** @return HasMany<TicketStatusHistory, $this> */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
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
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [TicketStatus::Resolved->value, TicketStatus::Archived->value, TicketStatus::Draft->value]);
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        $dateOnly = "time(due_date) = '00:00:00'";

        return $query->open()
            ->whereNotNull('due_date')
            ->whereRaw("(({$dateOnly} and due_date < ?) or (not ({$dateOnly}) and due_date < ?))", [now()->startOfDay(), now()]);
    }

    /**
     * Apply the list filters coming from TicketFilterRequest.
     *
     * @param  Builder<Ticket>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Ticket>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('reference', 'like', "%{$term}%")
                        ->orWhere('title', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhere('customer', 'like', "%{$term}%");
                });
            })
            ->when($filters['customer'] ?? null, fn (Builder $q, string $v) => $q->where('customer', 'like', "%{$v}%"))
            ->when($filters['type'] ?? null, fn (Builder $q, string $v) => $q->where('needs_tech', TicketType::from($v)->needsTech()))
            ->when($filters['team_id'] ?? null, fn (Builder $q, $v) => $q->where('team_id', $v))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $v) => $q->where('category_id', $v))
            ->when($filters['priority'] ?? null, fn (Builder $q, $v) => $q->where('priority', $v))
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            // A draft is private: it only shows when asked for explicitly, and then only to its creator (viewer_id).
            ->when(($filters['status'] ?? null) === TicketStatus::Draft->value, fn (Builder $q) => $q->where('created_by', $filters['viewer_id'] ?? 0))
            ->when(blank($filters['status'] ?? null), fn (Builder $q) => $q->whereNotIn('status', [TicketStatus::Draft->value, TicketStatus::Archived->value]))
            ->when($filters['assignee_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    public function isOverdue(): bool
    {
        if ($this->status->isClosed() || $this->status->isDraft() || $this->due_date === null) {
            return false;
        }

        $dateOnly = $this->due_date->format('H:i:s') === '00:00:00';

        return $dateOnly ? $this->due_date->lt(now()->startOfDay()) : $this->due_date->isPast();
    }
}
