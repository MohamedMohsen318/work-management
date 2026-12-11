<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Single entry point for the audit trail. Every change in the system ends up here,
 * either from a service (semantic events) or from a model observer (plain attribute changes).
 */
class ActivityLogService
{
    /** @param array<string, mixed> $properties */
    public function log(
        Model $subject,
        ActivityEvent $event,
        array $properties = [],
        ?string $description = null,
        ?User $causer = null,
    ): ActivityLog {
        $causer ??= Auth::user();

        return ActivityLog::query()->create([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'causer_id' => $causer?->getKey(),
            'event' => $event,
            'description' => $description,
            'properties' => $properties === [] ? null : $properties,
        ]);
    }

    /**
     * Log an attribute diff for the given model (only for the whitelisted attributes).
     *
     * @param  list<string>  $attributes
     */
    public function logChanges(Model $model, array $attributes): ?ActivityLog
    {
        $changes = [];

        foreach ($attributes as $attribute) {
            if ($model->wasChanged($attribute)) {
                $changes[$attribute] = [
                    'old' => $this->scalar($model->getOriginal($attribute)),
                    'new' => $this->scalar($model->getAttribute($attribute)),
                ];
            }
        }

        return $changes === [] ? null : $this->log($model, ActivityEvent::Updated, ['changes' => $changes]);
    }

    private function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i'),
            default => $value,
        };
    }
}
