<?php

declare(strict_types=1);

namespace App\Services\Rules;

use RuntimeException;

/**
 * Base class for every *expected* domain failure (a rule of the business was violated).
 *
 * These are not bugs: they are rendered as a flash error (web) or a 422 payload (JSON)
 * and logged as warnings on the "domain" channel – never as application errors.
 */
abstract class BusinessRuleException extends RuntimeException
{
    /** @return array<string, mixed> */
    public function context(): array
    {
        return [];
    }
}
