<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Traits\TicketVisibility;
use App\Observers\TicketObserver;
use App\Support\Timeline;
use App\Support\TimelineEntry;
use Carbon\CarbonInterface;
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
use Illuminate\Support\Collection;

/**
 * @property IssueCluster|null $cluster the recurrence cluster this ticket is an occurrence of
 */
#[ObservedBy([TicketObserver::class])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, SoftDeletes, TicketVisibility;

    /** Marks a reference that only exists between the INSERT and assignReference(), inside one transaction. */
    public const PENDING_REFERENCE_PREFIX = '~';

    /** The value of the company filter that means "the general tickets", i.e. no company at all. */
    public const NO_COMPANY_FILTER = '__none__';

    /**
     * status, created_by and the resolution columns are absent on purpose: they change only through
     * openedBy(), transitionTo(), publish(), resolve(), archive() and unarchive().
     *
     * @var list<string>
     */
    protected $fillable = [
        'reference', 'title', 'description', 'context', 'team_id', 'category', 'priority',
        'needs_tech', 'due_date', 'company_id', 'reporter_name',
    ];

    /** The token hash is a credential in one-way form: no view, JSON response or log ever needs it. */
    protected $hidden = ['share_token_hash'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'priority' => Priority::class,
            'status' => TicketStatus::class,
            'resolution_result' => ResolutionResult::class,
            'context' => 'array',
            'needs_tech' => 'boolean',
            'due_date' => 'datetime',
            'resolved_at' => 'datetime',
            'share_expires_at' => 'datetime',
            'occurrence_number' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** The human readable reference is derived from the primary key (no race conditions). */
    public function assignReference(): void
    {
        if (str_starts_with((string) $this->reference, self::PENDING_REFERENCE_PREFIX)) {
            $this->forceFill(['reference' => 'TKT-'.(1000 + $this->getKey())])->saveQuietly();
        }
    }

    /** Sets who creates the ticket and whether it starts as a draft. Call before the first save. */
    public function openedBy(User $creator, bool $draft = false): static
    {
        return $this->forceFill([
            'created_by' => $creator->getKey(),
            'status' => $draft ? TicketStatus::Draft : TicketStatus::Open,
        ]);
    }

    /** A move of the status machine. $clearResolution wipes the resolution in the same write (re-opening). */
    public function transitionTo(TicketStatus $to, bool $clearResolution = false): void
    {
        if (! $this->status->canTransitionTo($to)) {
            throw new InvalidStatusTransitionException($this->status, $to);
        }

        $attributes = ['status' => $to];

        if ($clearResolution) {
            $attributes += ['resolution_result' => null, 'resolution_summary' => null, 'resolved_at' => null, 'resolved_by' => null];
        }

        $this->forceFill($attributes)->save();
    }

    public function publish(): void
    {
        if (! $this->status->isDraft()) {
            throw new InvalidStatusTransitionException($this->status, TicketStatus::Open);
        }

        $this->transitionTo(TicketStatus::Open);
    }

    /**
     * The draft rule, stated once (OOP-02): a draft belongs to the person who created it and to nobody else, managers
     * included. TicketPolicy asks this method; the list query asks scopeDraftOf(), which is the same rule in SQL and
     * sits right beside it, so the two halves cannot drift apart.
     */
    public function isDraftOf(User $user): bool
    {
        return $this->status->isDraft() && (int) $this->created_by === (int) $user->getKey();
    }

    public function resolve(ResolutionResult $result, string $summary, User $by): void
    {
        if (! $this->status->canBeResolved()) { // a draft is published first, an archived ticket restored first
            throw new InvalidStatusTransitionException(
                $this->status,
                TicketStatus::Resolved,
                $this->status === TicketStatus::Resolved ? __('exceptions.already_resolved') : null,
            );
        }

        $this->forceFill([
            'status' => TicketStatus::Resolved,
            'resolution_result' => $result,
            'resolution_summary' => $summary,
            'resolved_at' => now(),
            'resolved_by' => $by->getKey(),
        ])->save();
    }

    public function archive(): void
    {
        $this->transitionTo(TicketStatus::Archived); // only a resolved ticket; the resolution is kept
    }

    public function unarchive(): void
    {
        if (! $this->status->isArchived()) {
            throw new InvalidStatusTransitionException($this->status, TicketStatus::Open);
        }

        $this->transitionTo(TicketStatus::Open, clearResolution: true);
    }

    /** The moment a due date runs out: a date without a time (stored as 00:00:00) lasts until the end of that day. */
    public static function deadlineOf(CarbonInterface $due): CarbonInterface
    {
        return $due->format('H:i:s') === '00:00:00' ? $due->copy()->endOfDay() : $due->copy();
    }

    /**
     * The customer as a company. withTrashed() on purpose: a company is soft-deleted while its archived tickets keep
     * pointing at it, and a report printed later must still name it.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /** A ticket with no company: a bug or an outage that belongs to no customer. A real case, not a missing value. */
    public function isGeneral(): bool
    {
        return $this->company_id === null;
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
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

    /** The recurrence cluster this ticket is an occurrence of, if any (paper 4.8.1). @return BelongsTo<IssueCluster, $this> */
    public function cluster(): BelongsTo
    {
        return $this->belongsTo(IssueCluster::class, 'cluster_id')->withTrashed();
    }

    /** Who overrode the open-task rule to close this ticket (paper 4.8.6). @return BelongsTo<User, $this> */
    public function closedWithOpenTasksBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_with_open_tasks_by')->withTrashed();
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

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<TicketComment, $this> every comment on the ticket, both threads, oldest first */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->oldest();
    }

    /** @return HasMany<TicketComment, $this> the notes staff write for each other */
    public function internalComments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->where('visibility', 'internal')->oldest();
    }

    /** @return HasMany<TicketComment, $this> the updates that are stored for the customer thread */
    public function customerComments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->where('visibility', 'customer')->oldest();
    }

    /** @return HasMany<Attachment, $this> the files hung on the ticket itself */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * The files the ticket owns, its comments' files included: one 10-file / 50 MB budget for the whole ticket.
     *
     * @return array{count: int, bytes: int}
     */
    public function attachmentUsage(): array
    {
        $rows = Attachment::query()
            ->where(function (Builder $query): void {
                $query->where('ticket_id', $this->getKey())
                    ->orWhereIn('ticket_comment_id', TicketComment::query()->where('ticket_id', $this->getKey())->select('id'));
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

    /** @return HasMany<TicketActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class)->latest('created_at')->latest('id');
    }

    /**
     * The timeline: activity rows and comments merged at read time (paper 2.6.1), newest first.
     *
     * @return Collection<int, TimelineEntry>
     */
    public function timeline(int $limit = 15): Collection
    {
        return app(Timeline::class)->forTicket($this, $limit);
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', TicketStatus::notOpenValues());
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
     * The SQL half of isDraftOf(): only the rows this person created. A null viewer matches no draft, which is what a
     * console command or a job sees.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeDraftOf(Builder $query, ?User $viewer): Builder
    {
        return $query->where($this->qualifyColumn('created_by'), $viewer?->getKey() ?? 0);
    }

    /**
     * Apply the list filters coming from TicketFilterRequest.
     *
     * @param  Builder<Ticket>  $query
     * @param  array<string, mixed>  $filters
     * @param  ?User  $viewer  Who is asking: the result is limited to Ticket::visibleTo($viewer), and it is the only
     *                         way to see drafts (their own). Null applies no visibility and matches no draft.
     * @return Builder<Ticket>
     */
    public function scopeFilter(Builder $query, array $filters, ?User $viewer = null): Builder
    {
        return $query
            ->when($viewer, fn (Builder $q, User $v) => $q->visibleTo($v))
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('reference', 'like', "%{$term}%")
                        ->orWhere('title', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%");

                    $inner->orWhere('reporter_name', 'like', "%{$term}%")
                        ->orWhereHas('company', fn (Builder $company) => $company->matchingName($term));
                });
            })
            // The company filter matches part of a company name, and NO_COMPANY_FILTER selects the general tickets.
            ->when($filters['company'] ?? null, function (Builder $q, string $v): void {
                if ($v === self::NO_COMPANY_FILTER) {
                    $q->where('kind', 'general');

                    return;
                }

                $q->whereHas('company', fn (Builder $company) => $company->matchingName($v));
            })
            ->when($filters['type'] ?? null, fn (Builder $q, string $v) => $q->where('needs_tech', TicketType::from($v)->needsTech()))
            ->when($filters['team_id'] ?? null, fn (Builder $q, $v) => $q->where('team_id', $v))
            ->when($filters['category'] ?? null, fn (Builder $q, $v) => $q->where('category', $v))
            ->when($filters['priority'] ?? null, fn (Builder $q, $v) => $q->where('priority', $v))
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            // A draft is private: it only shows when asked for explicitly, and then only to its creator, managers included.
            ->when(($filters['status'] ?? null) === TicketStatus::Draft->value, fn (Builder $q) => $q->draftOf($viewer))
            ->when(blank($filters['status'] ?? null), fn (Builder $q) => $q->whereNotIn('status', [TicketStatus::Draft->value, TicketStatus::Archived->value]))
            ->when($filters['assignee_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date !== null && self::deadlineOf($this->due_date)->lt(now());
    }
}
