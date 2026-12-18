<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\TicketCustomerLegacyRelations;
use App\Models\Traits\TicketCustomerLegacyBehavior;
use Illuminate\Database\Eloquent\Model;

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
