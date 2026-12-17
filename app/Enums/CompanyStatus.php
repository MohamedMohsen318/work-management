<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** The three states a company row may hold (document 2.1; the same vocabulary is a CHECK on the table). */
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
