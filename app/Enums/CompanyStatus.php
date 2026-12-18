<?php

declare(strict_types=1);

namespace App\Enums;

enum CompanyStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Paused = 'paused';
    case Ended = 'ended';

    public static function langKey(): string
    {
        return 'company_status';
    }
}
