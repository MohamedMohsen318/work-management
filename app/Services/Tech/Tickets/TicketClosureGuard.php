<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Services\Rules\ClosureReasonRequiredException;
use App\Services\Rules\TicketHasOpenTasksException;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;

/**
 * The closure guard: the open-task check and the reason requirement, in one place.
 *
 * Closing means any move into resolved or archived (TicketStatus::isClosed). With open tasks on the ticket, everyone
 * but the owner is refused; the owner may do it, but only with a written reason of at least ten characters. A ticket
 * with no open task closes exactly as it did before this phase.
 *
 * Only TicketWorkflowService calls this class; no controller does, so a new way to close a ticket cannot skip it.
 */
class TicketClosureGuard
{
    /** The minimum reason, in characters (not bytes) in both languages. */
    public const MINIMUM_REASON = 10;

    public function isClosing(TicketStatus $to): bool
    {
        return $to->isClosed();
    }

    /**
     * The ticket's own tasks that still count as open (TaskStatus::countsAsOpen: a draft is not open).
     *
     * @return list<array{id: int, reference: string}>
     */
    public function openTasks(Ticket $ticket): array
    {
        return Task::query()
            ->where('ticket_id', $ticket->getKey())
            ->whereIn('status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()))
            ->orderBy('id')
            ->get(['id', 'reference'])
            ->map(static fn (Task $task): array => ['id' => (int) $task->getKey(), 'reference' => (string) $task->reference])
            ->all();
    }

    /**
     * @return list<array{id: int, reference: string}> the open tasks the owner override covers; [] when the closure is
     *                                                 an ordinary one and needs no reason
     *
     * @throws TicketHasOpenTasksException when somebody other than the owner closes a ticket with open tasks
     * @throws ClosureReasonRequiredException when the owner closes one without a long enough reason
     */
    public function assertCanClose(Ticket $ticket, TicketStatus $to, User $actor, ?string $reason): array
    {
        if (! $this->isClosing($to)) {
            return [];
        }

        $open = $this->openTasks($ticket);

        if ($open === []) {
            return [];
        }

        if ((int) $ticket->created_by !== (int) $actor->getKey()) {
            throw new TicketHasOpenTasksException(array_map(static fn (array $task): string => $task['reference'], $open), (int) $ticket->getKey());
        }

        $reason = $this->normalizeReason($reason);

        if ($reason === null) {
            throw new ClosureReasonRequiredException(self::MINIMUM_REASON, true);
        }

        if (mb_strlen($reason) < self::MINIMUM_REASON) {
            throw new ClosureReasonRequiredException(self::MINIMUM_REASON, false);
        }

        return $open;
    }

    public function normalizeReason(?string $reason): ?string
    {
        $trimmed = trim((string) $reason);

        return $trimmed === '' ? null : $trimmed;
    }

    /** The open task references, for a message or an activity row. @param list<array{id: int, reference: string}> $tasks */
    public function references(array $tasks): string
    {
        return implode(', ', array_map(static fn (array $task): string => $task['reference'], $tasks));
    }
}
