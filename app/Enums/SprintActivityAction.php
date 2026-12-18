<?php

declare(strict_types=1);

namespace App\Enums;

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
