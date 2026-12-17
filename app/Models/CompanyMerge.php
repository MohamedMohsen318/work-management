<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per merge (document 2.2). It keeps the source company's name and slug even though that row still exists,
 * because the ledger has to survive a later purge of the source.
 */
class CompanyMerge extends Model
{
    public $timestamps = false;

    protected $fillable = ['from_company_id', 'into_company_id', 'from_name', 'from_slug', 'tickets_moved', 'clusters_moved', 'merged_by', 'merged_at'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['merged_at' => 'datetime', 'tickets_moved' => 'integer', 'clusters_moved' => 'integer'];
    }

    /** @return BelongsTo<Company, $this> */
    public function fromCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'from_company_id')->withTrashed();
    }

    /** @return BelongsTo<Company, $this> */
    public function intoCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'into_company_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by')->withTrashed();
    }
}
