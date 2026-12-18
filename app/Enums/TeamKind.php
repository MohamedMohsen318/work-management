<?php

declare(strict_types=1);

namespace App\Enums;

enum TeamKind: string
{
    use HasOptions;

    case Technical = 'technical';
    case Operations = 'operations';

    public static function langKey(): string
    {
        return 'team_kind';
    }
}
