<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\ResolutionResult;
use App\Enums\TicketStatus;
use App\Events\UserAssigned;
use App\Events\WorkItemStatusChanged;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Status moves, resolving and archiving: each in one transaction, on a locked row, with history and audit trail. */
class TicketWorkflowService
{
    public function __construct(
        private readonly ActivityLogService $activity,
        private readonly TicketPublicationService $publication,
    ) {}

    public function changeStatus(Ticket $ticket, TicketStatus $to, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $to, $actor): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $from = $locked->status;

            if ($from === $to) {
                return $locked;
            }

            $this->guard($locked, $to);
            $this->move($locked, $from, $to);
            $this->recordHistory($locked, $from, $to, $actor);
            $this->announce($locked, $from, $to, $actor);

            return $locked;
        });
    }

    public function resolve(Ticket $ticket, ResolutionResult $result, string $summary, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $result, $summary, $actor): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $from = $locked->status;

            $locked->resolve($result, $summary, $actor);

            $this->recordHistory($locked, $from, TicketStatus::Resolved, $actor);
            $this->activity->log($locked, ActivityEvent::Resolved, [
                'result' => $result->value, 'summary' => Str::limit($summary, 200),
                ...$this->resolutionSnapshot($locked),
            ], causer: $actor);

            WorkItemStatusChanged::dispatch($locked, $from->value, TicketStatus::Resolved->value, $actor);

            Log::channel('domain')->info('Ticket resolved', ['ticket' => $locked->reference, 'result' => $result->value, 'actor_id' => $actor->getKey()]);

            return $locked;
        });
    }

    public function recordHistory(Ticket $ticket, ?TicketStatus $from, TicketStatus $to, User $actor): void
    {
        TicketStatusHistory::query()->create([
            'ticket_id' => $ticket->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'owner' => $to->workflowOwner(),
            'changed_by' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }

    /** Refuses an illegal move, and a draft that is not complete enough to go live. */
    private function guard(Ticket $ticket, TicketStatus $to): void
    {
        if (! $ticket->status->canTransitionTo($to)) {
            throw new InvalidStatusTransitionException($ticket->status, $to);
        }

        if ($ticket->status->isDraft()) {
            $this->publication->assertReadyToPublish($ticket, $to);
        }
    }

    /** The write itself. Re-opening (and restoring from the archive) wipes the resolution; archiving keeps it. */
    private function move(Ticket $ticket, TicketStatus $from, TicketStatus $to): void
    {
        match (true) {
            $from->isDraft() => $ticket->publish(),
            $from->isArchived() => $ticket->unarchive(),
            $to->isArchived() => $ticket->archive(),
            default => $ticket->transitionTo($to, clearResolution: $this->reopens($from, $to)),
        };
    }

    private function announce(Ticket $ticket, TicketStatus $from, TicketStatus $to, User $actor): void
    {
        $this->activity->log($ticket, $this->reopens($from, $to) ? ActivityEvent::Reopened : ActivityEvent::StatusChanged, [
            'from' => $from->value, 'to' => $to->value,
        ], causer: $actor);

        if ($from->isDraft()) { // publishing is not a status change: the people on the ticket hear they were assigned
            $ticket->assignees()->get()->each(fn (User $assignee) => UserAssigned::dispatch($ticket, $assignee, $actor));
        } else {
            WorkItemStatusChanged::dispatch($ticket, $from->value, $to->value, $actor);
        }
    }

    private function reopens(TicketStatus $from, TicketStatus $to): bool
    {
        return $from === TicketStatus::Resolved && $to !== TicketStatus::Archived;
    }

    /**
     * Who held the ticket when it was resolved: stored in the "resolved" activity row (properties.assignees), the same
     * shape as the task_completed snapshot, so a report can credit the people of that moment and not today's assignees.
     * Reopening and resolving again writes a new row; the newest "resolved" row is the one that counts.
     *
     * @return array{assignees: list<array{id: int, name: string}>}
     */
    protected function resolutionSnapshot(Ticket $ticket): array
    {
        return ['assignees' => $ticket->assignees()->orderBy('users.id')->get(['users.id', 'users.name'])
            ->map(static fn (User $u): array => ['id' => (int) $u->id, 'name' => (string) $u->name])->values()->all()];
    }
}
