<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait IssueClusterRelations
{
    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** The cluster this one was folded into, if a company merge folded it. @return BelongsTo<self, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_cluster_id')->withTrashed();
    }

    /** @return HasMany<self, $this> */
    public function mergedClusters(): HasMany
    {
        return $this->hasMany(self::class, 'merged_into_cluster_id');
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'cluster_id')->orderBy('occurrence_number')->orderBy('id');
    }

    /** Every ticket, the deleted ones included: the counter counts them, so the page and the counter agree. */
    public function allTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'cluster_id')->withTrashed()->orderBy('occurrence_number')->orderBy('id');
    }
}
