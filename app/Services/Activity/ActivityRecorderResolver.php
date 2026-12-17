<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Contracts\ActivityRecorder;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Phase 4's binding of ActivityRecorder (architecture paper 5.4): one resolver keyed by subject type, four recorders,
 * and no caller that knows which table it is writing to. Phases 1 to 3 bound LegacyActivityRecorder here instead; the
 * call sites never changed, which is the whole point of the interface.
 */
final class ActivityRecorderResolver implements ActivityRecorder
{
    public function __construct(
        private readonly TicketActivityRecorder $tickets,
        private readonly TaskActivityRecorder $tasks,
        private readonly SprintActivityRecorder $sprints,
        private readonly UserEventRecorder $users,
    ) {}

    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void
    {
        match (true) {
            $subject instanceof Ticket => $this->tickets->record($subject, $action, $actor, $meta),
            $subject instanceof Task => $this->tasks->record($subject, $action, $actor, $meta),
            $subject instanceof Sprint => $this->sprints->record($subject, $action, $actor, $meta),
            $subject instanceof User => $this->users->record($subject, $action, $actor, $meta),
            default => throw new InvalidArgumentException('No activity table holds ['.$subject::class.'].'),
        };
    }
}
