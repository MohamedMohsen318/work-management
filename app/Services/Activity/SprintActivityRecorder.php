<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\SprintActivityAction;
use App\Models\Sprint;
use App\Models\SprintActivity;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/** Phase 4: a sprint's audit row lands in sprint_activities (architecture paper 2.6.1, 5.4). */
final class SprintActivityRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void
    {
        if (! $subject instanceof Sprint) {
            throw new InvalidArgumentException('The sprint recorder only writes sprint activity, not ['.$subject::class.'].');
        }

        $case = $action instanceof SprintActivityAction ? $action : SprintActivityAction::tryFrom((string) $action->value);

        if ($case === null) {
            throw new InvalidArgumentException('sprint_activities has no action called ['.$action->value.'].');
        }

        $actor ??= Auth::user();

        SprintActivity::query()->create([
            'sprint_id' => $subject->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $case,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => now(),
        ]);
    }
}
