<?php

declare(strict_types=1);

namespace App\Services\Rules;

use RuntimeException;

/**
 * M-1's down() refuses to drop the customer ledger while it still holds a customer text that M-2 has not put back on
 * its ticket. Dropping it there would delete the only copy of that text, so the rollback stops and says what to run.
 */
final class LedgerNotEmptyException extends RuntimeException
{
    public static function forCount(int $count): self
    {
        return new self(
            "ticket_customer_legacy still holds {$count} row(s) whose customer text is not on its ticket. "
            .'Run "php artisan migrate:rollback --step=1" first: M-2 restores tickets.customer from the ledger. '
            .'Then roll back M-1. Nothing was dropped.',
        );
    }
}
