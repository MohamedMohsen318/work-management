<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\ActivityRecorder;
use App\Enums\ResolutionResult;
use App\Enums\TaskStatus;
use App\Enums\TeamKind;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Enums\WorkflowOwner;
use App\Events\UserAssigned;
use App\Events\WorkItemStatusChanged;
use App\Exceptions\HandoffNoteRequiredException;
use App\Exceptions\HandoffWithOpenTasksException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Exceptions\ReturnWithActiveTasksException;
use App\Exceptions\TeamKindMismatchException;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Status moves, resolving and archiving: each in one transaction, on a locked row, with history and audit trail.
 *
 * The whole machine is paper 4.1 to 4.3. This service owns the order of the six refusals in 4.3 and nothing else:
 * which target a status allows is TicketStatus::allowedTransitions(), which role may make the move is
 * TicketStatus::transitionsFor(), and who may attempt a status change at all is TicketPolicy::updateStatus().
 *
 * Every move also carries the team: a status with a holding team kind is held by a team of that kind (4.1), so the
 * transition and the team write are one write, and a ticket can never sit in a status whose team kind disagrees.
 */
class TicketWorkflowService
{
    public function __construct(
        private readonly ActivityRecorder $activity,
        private readonly TicketPublicationService $publication,
        private readonly TicketPeopleService $people,
        private readonly TicketClosureGuard $closure,
        private readonly CustomerNotifier $customers,
    ) {}

    /**
     * @param  ?int  $receivingTeamId  the team named on the handoff / return form; required when the target status is
     *                                 held by a team of the other kind, ignored when the ticket keeps its team
     * @param  ?string  $note  the handoff comment (to technical) or the reason (back to operations)
     * @param  ?string  $closureReason  the written reason the owner needs to close a ticket that still has open tasks
     */
    public function changeStatus(
        Ticket $ticket,
        TicketStatus $to,
        User $actor,
        ?int $receivingTeamId = null,
        ?string $note = null,
        ?string $closureReason = null,
    ): Ticket {
        return DB::transaction(function () use ($ticket, $to, $actor, $receivingTeamId, $note, $closureReason): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $from = $locked->status;

            if ($from === $to) {
                return $locked;
            }

            $holding = $this->holdingKind($locked);
            $this->guard($locked, $from, $to, $actor, $holding, $receivingTeamId, $note, $closureReason);
            $targetTeam = $this->receivingTeam($to, $receivingTeamId, $holding, $locked);
            $this->assertTaskRules($locked, $from, $to);

            $before = [
                'owner' => $from->owner(),
                'team_id' => (int) $locked->team_id,
            ];

            // Reopening takes the closure record with it: the reason and the override are written into the reopened
            // row's meta and the columns are emptied in the same transaction (paper 4.8.6).
            $closure = $this->reopens($from, $to) ? [
                'closure_reason' => $locked->closure_reason,
                'closed_with_open_tasks_by' => $locked->closed_with_open_tasks_by,
            ] : null;

            $this->move($locked, $from, $to, $targetTeam);
            $this->announce($locked, $from, $to, $actor, $before, $note, $closure);
            $this->recordClosure($locked, $to, $actor, $closureReason);
            $this->clearClosure($locked, $closure);

            return $locked;
        });
    }

    /**
     * Resolving, then the customer's mail (phase 7, paper 4.4.3). The mail is dispatched after the transaction has
     * committed, never inside it: the job is queued and the ticket it reads must be the final row.
     */
    public function resolve(Ticket $ticket, ResolutionResult $result, string $summary, User $actor, ?string $closureReason = null): Ticket
    {
        $resolved = DB::transaction(function () use ($ticket, $result, $summary, $actor, $closureReason): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $from = $locked->status;

            // The same closure guard as a status move: resolving is a move into a closed status (paper 4.8.6).
            $this->closure->assertCanClose($locked, TicketStatus::Resolved, $actor, $closureReason);

            // Resolving is a row of the same table (paper 4.2), so the role rule is the same one.
            if (! TicketStatus::canTransition($actor->role, $from, TicketStatus::Resolved, $this->holdingKind($locked))) {
                throw new InvalidStatusTransitionException($from, TicketStatus::Resolved, __('workflow.transition_forbidden_for_role', [
                    'from' => $from->label(), 'to' => TicketStatus::Resolved->label(),
                ]));
            }

            $locked->resolve($result, $summary, $actor);

            $this->recordHistory($locked, $from, TicketStatus::Resolved, $actor, [
                'result' => $result->value, 'summary' => Str::limit($summary, 200),
                ...$this->resolutionSnapshot($locked),
            ], TicketActivityAction::Resolved);

            $this->recordClosure($locked, TicketStatus::Resolved, $actor, $closureReason);

            WorkItemStatusChanged::dispatch($locked, $from->value, TicketStatus::Resolved->value, $actor);

            Log::channel('domain')->info('Ticket resolved', ['ticket' => $locked->reference, 'result' => $result->value, 'actor_id' => $actor->getKey()]);

            return $locked;
        });

        // After the commit. One mail per resolution, and a recorded skip when the company has no address.
        $this->customers->ticketResolved($resolved, $actor);

        return $resolved;
    }

    /**
     * The one row a move writes (paper 4.5). It replaces the old history row and the old status_changed activity row
     * at once, which is why a move no longer shows twice in the timeline: the status pair, both workflow owners, both
     * teams, the actor and the note all live on the same row.
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordHistory(
        Ticket $ticket,
        ?TicketStatus $from,
        TicketStatus $to,
        User $actor,
        array $meta = [],
        ?TicketActivityAction $action = null,
    ): void {
        $this->activity->record($ticket, $action ?? TicketActivityAction::StatusChanged, $actor, [
            'from' => $from?->value,
            'to' => $to->value,
            'from_owner' => $from?->owner()?->value,
            'to_owner' => $to->owner()?->value,
            ...$meta,
        ]);
    }

    /**
     * The six refusals of paper 4.3, in order, each with its own message so no two read alike.
     */
    private function guard(
        Ticket $ticket,
        TicketStatus $from,
        TicketStatus $to,
        User $actor,
        ?TeamKind $holding,
        ?int $receivingTeamId,
        ?string $note,
        ?string $closureReason,
    ): void {
        // 1. The machine refuses it for everyone, the owner included.
        if (! $from->canTransitionTo($to)) {
            throw new InvalidStatusTransitionException($from, $to);
        }

        // A draft belongs to its creator, and that is the whole rule for row 1 of 4.2: the role map cannot express
        // authorship, so the authorship check replaces it here (4.3, step 6).
        if ($from->isDraft()) {
            if ((int) $ticket->created_by !== (int) $actor->getKey()) {
                throw new InvalidStatusTransitionException($from, $to, __('workflow.draft_not_creator'));
            }

            $this->publication->assertReadyToPublish($ticket, $to);

            return;
        }

        // 2. The move is legal but this role may not make it.
        if (! TicketStatus::canTransition($actor->role, $from, $to, $holding)) {
            throw new InvalidStatusTransitionException($from, $to, __('workflow.transition_forbidden_for_role', [
                'from' => $from->label(), 'to' => $to->label(),
            ]));
        }

        // 3. The target status has a holding kind, and the team that would hold it must have that kind.
        $required = $to->holdingKind();

        if ($required !== null) {
            $named = $receivingTeamId === null ? null : Team::query()->find($receivingTeamId);

            if ($receivingTeamId !== null && $named === null) {
                throw new TeamKindMismatchException($required->value);
            }

            if ($named !== null && TeamKinds::ofTeam($named) !== $required) {
                throw new TeamKindMismatchException($required->value, $named->name);
            }

            if ($named === null && $holding !== $required) {
                // No team named and the ticket's own team is of the other kind: the form must name the receiving team.
                throw new TeamKindMismatchException($required->value);
            }
        }

        // 3b. Resolving is its own action: it carries the result and the summary, so a plain status change never
        // lands there (the legacy rule this suite has always asserted, kept after the workflow rewrite).
        if ($to === TicketStatus::Resolved) {
            throw new InvalidStatusTransitionException($from, $to, __('workflow.resolve_needs_the_action'));
        }

        // 4. A handoff needs its comment, a return needs its reason.
        $direction = $this->noteDirection($from, $to);

        if ($direction !== null && trim((string) $note) === '') {
            throw new HandoffNoteRequiredException($direction);
        }

        // 5. The closure guard (paper 4.8.6): open tasks stop everyone but the owner, and the owner needs a reason.
        $this->closure->assertCanClose($ticket, $to, $actor, $closureReason);
    }

    /**
     * The team the ticket is held by after the move: unchanged for a status with no holding kind and for a move that
     * stays inside the same kind; the team named on the form when the kind changes.
     */
    private function receivingTeam(TicketStatus $to, ?int $receivingTeamId, ?TeamKind $holding, Ticket $ticket): ?int
    {
        $required = $to->holdingKind();

        if ($required === null) {
            return null;
        }

        if ($receivingTeamId !== null) {
            return (int) $receivingTeamId;
        }

        return $holding === $required ? (int) $ticket->team_id : null;
    }

    /**
     * Paper 4.7: operations may not hand over with open tasks; technical may return only with blocked tasks.
     */
    private function assertTaskRules(Ticket $ticket, TicketStatus $from, TicketStatus $to): void
    {
        $fromKind = $from->holdingKind();
        $toKind = $to->holdingKind();

        if ($toKind === TeamKind::Technical && $fromKind === TeamKind::Operations) {
            $open = $this->openTasks($ticket, TaskStatus::countsAsOpen());

            if ($open !== []) {
                throw new HandoffWithOpenTasksException($open);
            }
        }

        if ($to === TicketStatus::WaitingForOperations && $fromKind === TeamKind::Technical) {
            $active = $this->openTasks($ticket, array_values(array_filter(
                TaskStatus::countsAsOpen(),
                static fn (TaskStatus $status): bool => $status !== TaskStatus::Blocked,
            )));

            if ($active !== []) {
                throw new ReturnWithActiveTasksException($active);
            }
        }
    }

    /**
     * The ticket's own tasks that are still open, optionally narrowed to a set of statuses.
     *
     * @param  list<TaskStatus>  $statuses
     * @return list<string>
     */
    private function openTasks(Ticket $ticket, array $statuses): array
    {
        return Task::query()
            ->where('ticket_id', $ticket->getKey())
            ->whereIn('status', TaskStatus::valuesOf($statuses))
            ->orderBy('id')
            ->pluck('reference')
            ->map(static fn ($reference): string => (string) $reference)
            ->all();
    }

    /** The write itself. Re-opening (and restoring from the archive) wipes the resolution; archiving keeps it. */
    private function move(Ticket $ticket, TicketStatus $from, TicketStatus $to, ?int $teamId): void
    {
        match (true) {
            $from->isDraft() => $ticket->publish(),
            $from->isArchived() => $ticket->unarchive(),
            $to->isArchived() => $ticket->archive(),
            default => $ticket->transitionTo($to, clearResolution: $this->reopens($from, $to)),
        };

        if ($teamId !== null && (int) $ticket->team_id !== $teamId) {
            $ticket->forceFill(['team_id' => $teamId])->save();
        }
    }

    /**
     * One status_changed row (with both owners, both teams, the note and the pickup when this move is the pickup),
     * the assignee set and the notification (paper 4.5). The team change rides on the same row: paper 4.5 also asks
     * for a separate team_changed row, and that event name has no label home until phase 4 rebuilds the activity
     * inventory, so the two team ids are recorded here instead of inventing an event without a translation.
     *
     * @param  array{owner: ?WorkflowOwner, team_id: ?int}  $before
     * @param  array{closure_reason: ?string, closed_with_open_tasks_by: ?int}|null  $closure  the record a reopening moves out of the columns
     */
    private function announce(Ticket $ticket, TicketStatus $from, TicketStatus $to, User $actor, array $before, ?string $note, ?array $closure = null): void
    {
        $after = ['owner' => $to->owner(), 'team_id' => (int) $ticket->team_id];
        $people = $this->movePeople($ticket, $to->holdingKind(), $actor);

        $this->recordHistory($ticket, $from, $to, $actor, [
            'from_owner' => $before['owner']?->value,
            'to_owner' => $after['owner']?->value,
            'from_team_id' => $before['team_id'],
            'to_team_id' => $after['team_id'],
            'picked_up_by' => $to === TicketStatus::InProgress ? (int) $actor->getKey() : null,
            'note' => $note === null ? null : Str::limit($note, 200),
            'demoted' => $people['demoted'],
            'promoted' => $people['promoted'],
            ...($closure === null ? [] : ['closure' => $closure]),
        ], $this->reopens($from, $to) ? TicketActivityAction::Reopened : TicketActivityAction::StatusChanged);

        if ($from->isDraft()) { // publishing is not a status change: the people on the ticket hear they were assigned
            $ticket->assignees()->get()->each(fn (User $assignee) => UserAssigned::dispatch($ticket, $assignee, $actor));
        } else {
            WorkItemStatusChanged::dispatch($ticket, $from->value, $to->value, $actor);
        }
    }

    /**
     * Paper 4.6, answer 2: an assignee belongs to the team that holds the ticket. On a handoff the leaving team's
     * assignees become followers (they keep read access), and on the return they are promoted back in the same
     * transaction, from the list this service recorded when it demoted them.
     *
     * @return array{demoted: list<int>, promoted: list<int>}
     */
    private function movePeople(Ticket $ticket, ?TeamKind $kind, User $actor): array
    {
        if ($kind === null) {
            return ['demoted' => [], 'promoted' => []];
        }

        $assignees = $ticket->assignees()->get();
        $followers = $ticket->followers()->get();

        $demote = $assignees
            ->filter(fn (User $person): bool => $person->role !== UserRole::Owner && TeamKinds::ofUser($person) !== $kind)
            ->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        $wasDemoted = $this->lastDemoted($ticket);

        $promote = $followers
            ->filter(fn (User $person): bool => in_array((int) $person->getKey(), $wasDemoted, true)
                && $person->is_active
                && TeamKinds::ofUser($person) === $kind)
            ->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        if ($demote === [] && $promote === []) {
            return ['demoted' => [], 'promoted' => []];
        }

        $assigneeIds = $assignees->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $newAssignees = array_values(array_unique([...array_diff($assigneeIds, $demote), ...$promote]));

        $followerIds = $followers->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $newFollowers = array_values(array_unique([...array_diff($followerIds, $promote), ...$demote]));

        $this->people->syncAssignees($ticket, $newAssignees, $actor);
        $this->people->syncFollowers($ticket, $newFollowers, $actor, log: false);

        return ['demoted' => $demote, 'promoted' => $promote];
    }

    /**
     * The people the handoff demoted, so the return can promote exactly them. The newest row that demoted somebody is
     * the one that matters: the pickup and every move inside one team write rows with an empty list, and those must
     * not erase the record of who was set aside.
     *
     * @return list<int>
     */
    private function lastDemoted(Ticket $ticket): array
    {
        $rows = TicketActivity::query()
            ->where('ticket_id', $ticket->getKey())
            ->whereIn('action', [TicketActivityAction::StatusChanged->value, TicketActivityAction::Reopened->value])
            ->latest('id')
            ->limit(50)
            ->get();

        foreach ($rows as $row) {
            $demoted = $row->meta['demoted'] ?? [];

            if (is_array($demoted) && $demoted !== []) {
                return array_values(array_map('intval', $demoted));
            }
        }

        return [];
    }

    /**
     * A closure that needed the owner override stores the reason and who overrode the open-task rule; an ordinary
     * closure stores neither, so the columns never claim a reason that was not given.
     *
     * @param  list<array{id: int, reference: string}>  $openTasks
     */
    private function recordClosure(Ticket $ticket, TicketStatus $to, User $actor, ?string $reason): void
    {
        if (! $to->isClosed()) {
            return;
        }

        $open = $this->closure->openTasks($ticket);
        $written = $open === [] ? null : $this->closure->normalizeReason($reason);

        $ticket->forceFill([
            'closure_reason' => $written,
            'closed_with_open_tasks_by' => $written === null ? null : $actor->getKey(),
        ])->save();

        if ($written === null) {
            return;
        }

        $references = $this->closure->references($open);

        $this->activity->record($ticket, TicketActivityAction::ClosedWithOpenTasks, $actor, [
            'reason' => $written,
            'open_tasks' => array_map(static fn (array $task): string => $task['reference'], $open),
            'name' => $references,
            'count' => count($open),
        ]);
    }

    /**
     * A live ticket never carries a reason for a closure that has ended: the reopening moved it into its own activity
     * row, so the columns go back to null in the same transaction.
     *
     * @param  array{closure_reason: ?string, closed_with_open_tasks_by: ?int}|null  $closure
     */
    private function clearClosure(Ticket $ticket, ?array $closure): void
    {
        if ($closure === null) {
            return;
        }

        $ticket->forceFill(['closure_reason' => null, 'closed_with_open_tasks_by' => null])->save();
    }

    private function reopens(TicketStatus $from, TicketStatus $to): bool
    {
        return $from === TicketStatus::Resolved && $to !== TicketStatus::Archived;
    }

    /** Which note a move needs, or null when it needs none. */
    private function noteDirection(TicketStatus $from, TicketStatus $to): ?string
    {
        $fromKind = $from->holdingKind();
        $toKind = $to->holdingKind();

        if ($toKind === TeamKind::Technical && $fromKind !== TeamKind::Technical) {
            return 'handoff';
        }

        if ($toKind === TeamKind::Operations && $fromKind === TeamKind::Technical) {
            return 'return';
        }

        return null;
    }

    private function holdingKind(Ticket $ticket): ?TeamKind
    {
        return TeamKinds::ofTicket($ticket);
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
