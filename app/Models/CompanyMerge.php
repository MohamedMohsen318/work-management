<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\CompanyMergeRelations;
use App\Models\Traits\CompanyMergeBehavior;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per merge. It keeps the source company's name and slug even though that row still exists,
 * because the ledger has to survive a later purge of the source.
 */
class CompanyMerge extends Model
{
    use CompanyMergeBehavior, CompanyMergeRelations;

    protected $fillable = [
        'from_company_id',
        'into_company_id',
        'from_name',
        'from_slug',
        'tickets_moved',
        'clusters_moved',
        'merged_by',
        'merged_at',
    ];

    protected $casts = [
        'merged_at' => 'datetime',
        'tickets_moved' => 'integer',
        'clusters_moved' => 'integer',
    ];
}
