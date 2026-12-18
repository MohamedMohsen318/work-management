<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Company;
use App\Services\Search\ArabicSearch;
use Illuminate\Database\Eloquent\Builder;

trait CompanyScopes
{
    /**
     * Search company names and contact fields. The caller still owns visibility.
     *
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($term): void {
            $inner->matchingName($term)->orWhere('contact_name', 'like', "%{$term}%")->orWhere('contact_email', 'like', "%{$term}%");
        });
    }

    /**
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopeMatchingName(Builder $query, string $term): Builder
    {
        if (! ArabicSearch::hasArabic($term)) {
            return $query->where('name', 'like', "%{$term}%");
        }
        $name = ArabicSearch::comparable('companies.name');
        $needle = ArabicSearch::comparable('CONVERT(? USING utf8mb4)');

        return $query->whereRaw("{$needle} <> '' AND {$name} COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', {$needle}, '%')", [$term, $term]);
    }

    /**
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return $status === null || $status === '' ? $query : $query->where('status', $status);
    }
}
