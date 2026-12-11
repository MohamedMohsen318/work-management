<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ResolutionResult: string
{
    use HasOptions;

    case Fixed = 'fixed';
    case WontFix = 'wont_fix';
    case Duplicate = 'duplicate';

    public static function langKey(): string
    {
        return 'resolution_result';
    }
}
