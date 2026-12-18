<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Models\Relations\IssueClusterRelations;
use App\Models\Traits\IssueClusterBehavior;
use App\Models\Traits\IssueClusterScopes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A recurring problem: the row that says these tickets are the same thing, how often it came back and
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
    use IssueClusterBehavior, IssueClusterRelations, IssueClusterScopes, SoftDeletes;

    protected $fillable = [
        'title',
        'scope',
        'company_id',
        'root_cause',
        'status',
        'first_seen_at',
        'last_seen_at',
        'created_by',
        'merged_into_cluster_id',
    ];

    protected $casts = [
        'scope' => ClusterScope::class,
        'status' => ClusterStatus::class,
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'occurrences_count' => 'integer',
        'merged_into_cluster_id' => 'integer',
    ];
}
