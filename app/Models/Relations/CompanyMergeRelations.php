<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait CompanyMergeRelations
{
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
