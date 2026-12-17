<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Contracts\ActivityRecorder;
use App\Enums\ActivityEvent;
use App\Models\User;
use App\Services\ActivityLogService;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** Phases 1 to 3: every activity row still lands in activity_logs, through the one service that already writes it. */
final class LegacyActivityRecorder implements ActivityRecorder
{
    public function __construct(private readonly ActivityLogService $activity) {}

    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void
    {
        $event = $action instanceof ActivityEvent ? $action : ActivityEvent::tryFrom((string) $action->value);

        if ($event === null) {
            throw new InvalidArgumentException('The legacy activity table has no event called ['.$action->value.'].');
        }

        $this->activity->log($subject, $event, $meta, causer: $actor);
    }
}
