<?php

declare(strict_types=1);

namespace App\Services\Rules;

use RuntimeException;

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
