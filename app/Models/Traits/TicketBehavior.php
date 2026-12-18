<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\ResolutionResult;
use App\Enums\TicketStatus;
use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Activity\Timeline;
use App\Services\Activity\TimelineEntry;
use App\Services\Rules\InvalidStatusTransitionException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

trait TicketBehavior
{
    public function getHidden(): array
    {
        return [...parent::getHidden(), 'share_token_hash'];
    }

    public const PENDING_REFERENCE_PREFIX = '~';

    public const NO_COMPANY_FILTER = '__none__';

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
        return $this->forceFill(['created_by' => $creator->getKey(), 'status' => $draft ? TicketStatus::Draft : TicketStatus::Open]);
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
        if (! $this->status->canBeResolved()) {
            // a draft is published first, an archived ticket restored first
            throw new InvalidStatusTransitionException($this->status, TicketStatus::Resolved, $this->status === TicketStatus::Resolved ? __('exceptions.already_resolved') : null);
        }
        $this->forceFill(['status' => TicketStatus::Resolved, 'resolution_result' => $result, 'resolution_summary' => $summary, 'resolved_at' => now(), 'resolved_by' => $by->getKey()])->save();
    }

    public function archive(): void
    {
        $this->transitionTo(TicketStatus::Archived);
        // only a resolved ticket; the resolution is kept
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

    /** A ticket with no company: a bug or an outage that belongs to no customer. A real case, not a missing value. */
    public function isGeneral(): bool
    {
        return $this->company_id === null;
    }

    /**
     * The files the ticket owns, its comments' files included: one 10-file / 50 MB budget for the whole ticket.
     *
     * @return array{count: int, bytes: int}
     */
    public function attachmentUsage(): array
    {
        $rows = Attachment::query()->where(function (Builder $query): void {
            $query->where('ticket_id', $this->getKey())->orWhereIn('ticket_comment_id', TicketComment::query()->where('ticket_id', $this->getKey())->select('id'));
        })->toBase()->selectRaw('count(*) as files, coalesce(sum(size), 0) as bytes')->first();

        return ['count' => (int) ($rows->files ?? 0), 'bytes' => (int) ($rows->bytes ?? 0)];
    }

    /**
     * The timeline: activity rows and comments merged at read time, newest first.
     *
     * @return Collection<int, TimelineEntry>
     */
    public function timeline(int $limit = 15): Collection
    {
        return app(Timeline::class)->forTicket($this, $limit);
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date !== null && self::deadlineOf($this->due_date)->lt(now());
    }
}
