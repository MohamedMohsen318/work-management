<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Company;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait TicketCustomerLegacyRelations
{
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
