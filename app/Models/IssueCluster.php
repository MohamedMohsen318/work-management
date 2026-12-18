<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A recurring problem (paper 4.8.1): the row that says these tickets are the same thing, how often it came back and
 * when it was last seen.
 *
 * The three counters are written by App\Services\IssueClusterService and by nothing else: occurrences_count moves in
 * one atomic statement per link and unlink, and first_seen_at / last_seen_at come from the tickets themselves.
 * `php artisan clusters:reconcile` recounts all three from the tickets and reports a disagreement, so a hand edit
 * shows up as a finding instead of staying true by accident.
 *
 * A cluster is never deleted to make it disappear: it is closed (status resolved) or folded into another one by a
 * company merge (merged_into_cluster_id). Soft delete exists for a row created by mistake that holds no ticket, and
 * the tickets that do point at a cluster keep it (the foreign key is SET NULL, not CASCADE).
 *
 * @property string $title
 * @property ClusterScope $scope
 * @property int|null $company_id
 * @property string|null $root_cause
 * @property ClusterStatus $status
 * @property int $occurrences_count
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property int|null $merged_into_cluster_id
 */
class IssueCluster extends Model
{
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['title', 'scope', 'company_id', 'root_cause', 'status', 'first_seen_at', 'last_seen_at', 'created_by', 'merged_into_cluster_id'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'scope' => ClusterScope::class,
            'status' => ClusterStatus::class,
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'occurrences_count' => 'integer',
            'merged_into_cluster_id' => 'integer',
        ];
    }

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

    public function isResolved(): bool
    {
        return $this->status === ClusterStatus::Resolved;
    }

    public function isMerged(): bool
    {
        return $this->merged_into_cluster_id !== null;
    }
}
