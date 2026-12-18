<?php

declare(strict_types=1);

namespace App\Enums;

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
