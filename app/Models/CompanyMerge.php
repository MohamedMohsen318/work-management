<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\CompanyMergeRelations;
use App\Models\Traits\CompanyMergeBehavior;
use Illuminate\Database\Eloquent\Model;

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
