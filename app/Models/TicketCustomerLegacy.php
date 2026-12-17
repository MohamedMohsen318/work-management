<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The permanent per-ticket ledger (document 2.3): the exact text tickets.customer held before phase 1, and what the
 * backfill decided about it. It is the only source the M-2 rollback may read, and it stays for 90 days after the
 * phase is accepted, until M-11 drops it.
 *
 * Rows are written by the migration, never by the application: this model exists to read them (the tests, a support
 * query, and M-11's own approval check).
 */
class TicketCustomerLegacy extends Model
{
    public const MAPPED = 'mapped';

    public const MERGED = 'merged';

    public const RECLASSIFIED = 'reclassified';

    public const EMPTY = 'empty';

    public $timestamps = false;

    protected $table = 'ticket_customer_legacy';

    protected $fillable = ['ticket_id', 'raw_customer', 'normalized_customer', 'company_id', 'outcome', 'backfilled_at'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['backfilled_at' => 'datetime'];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }
}
