<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Company;
use App\Models\CompanyMerge;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait CompanyRelations
{
    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<CompanyMerge, $this> */
    public function mergesFrom(): HasMany
    {
        return $this->hasMany(CompanyMerge::class, 'from_company_id');
    }

    /** @return HasMany<CompanyMerge, $this> */
    public function mergesInto(): HasMany
    {
        return $this->hasMany(CompanyMerge::class, 'into_company_id');
    }
}