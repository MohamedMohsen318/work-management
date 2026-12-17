<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\UserEventAction;
use App\Models\User;
use App\Models\UserEvent;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/** Phase 4: an account event lands in user_events (architecture paper 2.6.1, 5.4). */
final class UserEventRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void
    {
        if (! $subject instanceof User) {
            throw new InvalidArgumentException('The user recorder only writes account events, not ['.$subject::class.'].');
        }

        $case = $action instanceof UserEventAction ? $action : UserEventAction::tryFrom((string) $action->value);

        if ($case === null) {
            throw new InvalidArgumentException('user_events has no action called ['.$action->value.'].');
        }

        $actor ??= Auth::user();

        UserEvent::query()->create([
            'user_id' => $subject->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $case,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => now(),
        ]);
    }
}
