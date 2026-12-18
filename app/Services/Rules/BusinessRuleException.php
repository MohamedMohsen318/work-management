<?php

declare(strict_types=1);

namespace App\Services\Rules;

use RuntimeException;

abstract class BusinessRuleException extends RuntimeException
{
    /** @return array<string, mixed> */
    public function context(): array
    {
        return [];
    }
}
