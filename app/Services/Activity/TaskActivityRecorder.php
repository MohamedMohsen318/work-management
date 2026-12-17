<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\TaskActivityAction;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/** Phase 4: a task's audit row lands in task_activities (architecture paper 2.6.1, 5.4). */
final class TaskActivityRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void
    {
        if (! $subject instanceof Task) {
            throw new InvalidArgumentException('The task recorder only writes task activity, not ['.$subject::class.'].');
        }

        $case = $action instanceof TaskActivityAction ? $action : TaskActivityAction::tryFrom((string) $action->value);

        if ($case === null) {
            throw new InvalidArgumentException('task_activities has no action called ['.$action->value.'].');
        }

        $actor ??= Auth::user();

        TaskActivity::query()->create([
            'task_id' => $subject->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $case,
            'from_status' => $case->carriesStatus() ? $this->status($meta['from'] ?? null) : null,
            'to_status' => $case->carriesStatus() ? $this->status($meta['to'] ?? null) : null,
            'sprint_id' => isset($meta['sprint_id']) ? (int) $meta['sprint_id'] : null,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => now(),
        ]);
    }

    private function status(mixed $value): ?string
    {
        return is_string($value) && TaskStatus::tryFrom($value) !== null ? $value : null;
    }
}
