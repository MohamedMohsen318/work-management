<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SprintStatus: string
{
    use HasOptions;

    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public static function langKey(): string
    {
        return 'sprint_status';
    }

    /** Tasks can only be added to sprints that have not been closed yet. */
    public function acceptsTasks(): bool
    {
        return in_array($this, [self::Planned, self::Active], true);
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }
}
