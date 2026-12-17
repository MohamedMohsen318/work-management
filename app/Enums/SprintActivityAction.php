<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Every audited thing that can happen to a sprint (architecture paper 2.6.1). Stored in sprint_activities.action. */
enum SprintActivityAction: string
{
    use HasOptions;

    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case SprintActivated = 'sprint_activated';
    case SprintCompleted = 'sprint_completed';
    case SprintCancelled = 'sprint_cancelled';

    public static function langKey(): string
    {
        return 'activity_action';
    }
}
