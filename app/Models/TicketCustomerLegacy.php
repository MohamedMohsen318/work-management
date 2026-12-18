<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\TicketCustomerLegacyRelations;
use App\Models\Traits\TicketCustomerLegacyBehavior;
use Illuminate\Database\Eloquent\Model;

/**
 * The permanent per-ticket ledger: the exact text tickets.customer held before phase 1, and what the
 * backfill decided about it. It is the only source the M-2 rollback may read, and it stays for 90 days after the
 * phase is accepted, until M-11 drops it.
 *
 * Rows are written by the migration, never by the application: this model exists to read them (the tests, a support
 * query, and M-11's own approval check).
 */
class TicketCustomerLegacy extends Model
{
    use TicketCustomerLegacyBehavior, TicketCustomerLegacyRelations;

    protected $fillable = [
        'ticket_id',
        'raw_customer',
        'normalized_customer',
        'company_id',
        'outcome',
        'backfilled_at',
    ];

    protected $casts = [
        'backfilled_at' => 'datetime',
    ];
}
