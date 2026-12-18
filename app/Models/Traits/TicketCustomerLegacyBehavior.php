<?php

declare(strict_types=1);

namespace App\Models\Traits;

trait TicketCustomerLegacyBehavior
{
    public function getTable()
    {
        return 'ticket_customer_legacy';
    }

    public const MAPPED = 'mapped';

    public const MERGED = 'merged';

    public const RECLASSIFIED = 'reclassified';

    public const EMPTY = 'empty';

    public function usesTimestamps(): bool
    {
        return false;
    }
}
