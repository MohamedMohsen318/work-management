<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\ClusterScope;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

trait IssueClusterScopes
{
    /** @param Builder<self> $query */
    public function scopeSystemWide(Builder $query): Builder
    {
        return $query->where('scope', ClusterScope::System->value);
    }

    /** @param Builder<self> $query */
    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        return $query->where('scope', ClusterScope::Company->value)->where('company_id', $companyId);
    }
}