<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** The few audited things that happen to an account (architecture paper 2.6.1). Stored in user_events.action. */
enum UserEventAction: string
{
    use HasOptions;

    case RoleChanged = 'role_changed';
    case Activated = 'activated';
    case Deactivated = 'deactivated';

    public static function langKey(): string
    {
        return 'activity_action';
    }
}
