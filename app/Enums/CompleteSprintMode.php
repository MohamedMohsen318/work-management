<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** What happens to unfinished tasks when a sprint is completed. */
enum CompleteSprintMode: string
{
    use HasOptions;

    case NextSprint = 'next_sprint';
    case Backlog = 'backlog';

    public static function langKey(): string
    {
        return 'complete_mode';
    }
}
