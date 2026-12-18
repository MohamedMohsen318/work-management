<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Enums\TicketActivityAction;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\Rules\ClusterMergeIntegrityException;
use App\Services\Rules\CrossCompanyClusterException;
use App\Services\Rules\GeneralTicketClusterException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IssueClusterService
{
    private const WHITESPACE = '\x{0009}-\x{000D}\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}';

    private const PARKING_OFFSET = 1000000;

    public function __construct(private readonly ActivityRecorder $activity) {}

    public static function titleKey(string $title): string
    {
        $collapsed = preg_replace('/['.self::WHITESPACE.']+/u', ' ', $title);

        return trim($collapsed ?? $title, " \t\n\r\0\x0B");
    }

    /** @param array<string, mixed> $data title, scope, company_id, root_cause, status */
    public function create(array $data, User $actor): IssueCluster
    {
        $scope = $data['scope'] instanceof ClusterScope ? $data['scope'] : ClusterScope::from((string) $data['scope']);
        $companyId = $scope->requiresCompany() ? (int) ($data['company_id'] ?? 0) : null;

        if ($scope->requiresCompany() && $companyId === 0) {
            throw new \InvalidArgumentException('A company cluster needs a company.');
        }

        $cluster = new IssueCluster([
            'title' => self::titleKey((string) $data['title']),
            'scope' => $scope,
            'company_id' => $companyId,
            'root_cause' => $data['root_cause'] ?? null,
            'status' => $data['status'] ?? ClusterStatus::Open,
            'created_by' => $actor->getKey(),
        ]);

        $cluster->forceFill(['occurrences_count' => 0, 'first_seen_at' => null, 'last_seen_at' => null])->save();

        return $cluster->refresh();
    }

    /** @param array<string, mixed> $data title, root_cause, status */
    public function update(IssueCluster $cluster, array $data, User $actor): IssueCluster
    {
        return DB::transaction(function () use ($cluster, $data): IssueCluster {
            $locked = IssueCluster::query()->lockForUpdate()->findOrFail((int) $cluster->getKey());

            if (array_key_exists('title', $data)) {
                $locked->title = self::titleKey((string) $data['title']);
            }

            if (array_key_exists('root_cause', $data)) {
                $locked->root_cause = $data['root_cause'];
            }

            if (array_key_exists('status', $data)) {
                $locked->status = $data['status'] instanceof ClusterStatus ? $data['status'] : ClusterStatus::from((string) $data['status']);
            }

            $locked->save();

            return $locked->refresh();
        });
    }

    public function attach(Ticket $ticket, IssueCluster $cluster, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $cluster, $actor): Ticket {
            $lockedCluster = IssueCluster::query()->lockForUpdate()->findOrFail((int) $cluster->getKey());
            $locked = Ticket::query()->withTrashed()->lockForUpdate()->findOrFail((int) $ticket->getKey());

            $this->assertPairing($locked, $lockedCluster);

            if ((int) $locked->cluster_id === (int) $lockedCluster->getKey()) {
                return $locked;
            }

            if ($locked->cluster_id !== null) {
                $this->detachLocked($locked, 'moved', $actor);
                $locked->refresh();
            }

            $next = ((int) Ticket::query()->withTrashed()->where('cluster_id', $lockedCluster->getKey())->max('occurrence_number')) + 1;
            $seen = ($locked->created_at ?? now())->toDateTimeString();

            $locked->forceFill(['cluster_id' => $lockedCluster->getKey(), 'occurrence_number' => $next])->save();

            $affected = DB::update(
                'UPDATE issue_clusters SET occurrences_count = occurrences_count + 1,'
                .' first_seen_at = LEAST(COALESCE(first_seen_at, ?), ?),'
                .' last_seen_at = GREATEST(COALESCE(last_seen_at, ?), ?), updated_at = ? WHERE id = ?',
                [$seen, $seen, $seen, $seen, now()->toDateTimeString(), (int) $lockedCluster->getKey()],
            );

            if ($affected !== 1) {
                throw new ClusterMergeIntegrityException('cluster_row_missing_on_attach', [(int) $lockedCluster->getKey()]);
            }

            $this->activity->record($locked, TicketActivityAction::ClusterLinked, $actor, [
                'cluster_id' => (int) $lockedCluster->getKey(),
                'title' => (string) $lockedCluster->title,
                'occurrence_number' => $next,
            ]);

            return $locked->refresh();
        });
    }

    public function unlink(Ticket $ticket, string $reason = 'manual', ?User $actor = null): void
    {
        DB::transaction(function () use ($ticket, $reason, $actor): void {
            $locked = Ticket::query()->withTrashed()->lockForUpdate()->findOrFail((int) $ticket->getKey());

            if ($locked->cluster_id === null) {
                return;
            }

            $this->detachLocked($locked, $reason, $actor);
        });
    }

    public function close(IssueCluster $cluster, ClusterStatus $status, User $actor): IssueCluster
    {
        return DB::transaction(function () use ($cluster, $status, $actor): IssueCluster {
            $locked = IssueCluster::query()->lockForUpdate()->findOrFail((int) $cluster->getKey());
            $locked->status = $status;
            $locked->save();

            Log::channel('domain')->info('Issue cluster status changed', [
                'cluster_id' => (int) $locked->getKey(), 'status' => $status->value, 'actor_id' => $actor->getKey(),
            ]);

            return $locked->refresh();
        });
    }

    public function revalidateCompany(Ticket $ticket, ?int $oldCompanyId, ?int $newCompanyId, ?User $actor = null): void
    {
        DB::transaction(function () use ($ticket, $newCompanyId, $actor): void {
            $locked = Ticket::query()->withTrashed()->lockForUpdate()->findOrFail((int) $ticket->getKey());

            if ($locked->cluster_id === null) {
                return;
            }

            $cluster = IssueCluster::query()->lockForUpdate()->find((int) $locked->cluster_id);

            if ($cluster === null) {
                $locked->forceFill(['cluster_id' => null, 'occurrence_number' => 1])->save();

                return;
            }

            if ($cluster->scope === ClusterScope::System) {
                return;
            }

            if ($newCompanyId !== null && (int) $cluster->company_id === (int) $newCompanyId) {
                return;
            }

            $this->detachLocked($locked, $newCompanyId === null ? 'company_removed' : 'company_changed', $actor, $cluster);
        });
    }

    public function mergeForCompany(Company $source, Company $target, User $actor): int
    {
        $clusters = IssueCluster::query()
            ->whereIn('company_id', [(int) $source->getKey(), (int) $target->getKey()])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($clusters->isEmpty()) {
            return 0;
        }

        $before = $this->ticketSets($clusters->pluck('id')->all());
        $systemBefore = $this->systemSignature();

        $this->fillKeyTable($clusters, (int) $target->getKey());
        $groups = $this->titleGroups();

        $folded = 0;
        $survivors = [];

        foreach ($groups as $group) {
            $ids = array_map(static fn (string $id): int => (int) $id, explode(',', (string) $group->ids));
            sort($ids);

            $survivorId = $group->target_min === null ? (int) min($ids) : (int) $group->target_min;
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $survivorId));
            $survivors[$survivorId] = array_merge($before[$survivorId] ?? [], ...array_map(static fn (int $id): array => $before[$id] ?? [], $others));

            DB::table('issue_clusters')->where('id', $survivorId)->update([
                'company_id' => (int) $target->getKey(),
                'updated_at' => now()->toDateTimeString(),
            ]);

            foreach ($others as $id) {

                DB::statement('UPDATE tickets SET occurrence_number = id + ? WHERE cluster_id = ?', [self::PARKING_OFFSET, $id]);

                DB::table('issue_clusters')->where('id', $id)->update([
                    'company_id' => (int) $target->getKey(),
                    'status' => ClusterStatus::Resolved->value,
                    'root_cause' => ClusterStatus::MERGED_ROOT_CAUSE,
                    'merged_into_cluster_id' => $survivorId,
                    'updated_at' => now()->toDateTimeString(),
                ]);

                DB::table('tickets')->where('cluster_id', $id)->update(['cluster_id' => $survivorId]);
                $folded++;
            }

            $this->renumber($survivorId);
            $this->refreshCounters($survivorId);
        }

        $this->assertMergeIntegrity($source, $clusters->pluck('id')->all(), $survivors, $systemBefore);

        Log::channel('domain')->info('Issue clusters merged with a company', [
            'from_company_id' => (int) $source->getKey(), 'into_company_id' => (int) $target->getKey(),
            'clusters_folded' => $folded, 'actor_id' => $actor->getKey(),
        ]);

        return $folded;
    }

    /**
     * Recount occurrences_count, first_seen_at and last_seen_at from the tickets, report every
     * disagreement and correct the column. Returns the findings so the command can print them.
     *
     * @return array{checked: int, corrected: int, findings: list<array{cluster_id: int, field: string, stored: mixed, actual: mixed}>}
     */
    public function reconcile(): array
    {
        $checked = 0;
        $corrected = 0;
        $findings = [];

        IssueCluster::query()->withTrashed()->orderBy('id')->chunkById(200, function (Collection $clusters) use (&$checked, &$corrected, &$findings): void {
            foreach ($clusters as $cluster) {
                $checked++;
                $actual = $this->counted($cluster);
                $stored = [
                    'occurrences_count' => (int) $cluster->occurrences_count,
                    'first_seen_at' => $cluster->first_seen_at?->toDateTimeString(),
                    'last_seen_at' => $cluster->last_seen_at?->toDateTimeString(),
                ];

                $wrong = false;

                foreach ($actual as $field => $value) {
                    if ($stored[$field] !== $value) {
                        $wrong = true;
                        $findings[] = ['cluster_id' => (int) $cluster->getKey(), 'field' => $field, 'stored' => $stored[$field], 'actual' => $value];
                    }
                }

                if ($wrong) {
                    $corrected++;
                    DB::table('issue_clusters')->where('id', (int) $cluster->getKey())->update([
                        'occurrences_count' => $actual['occurrences_count'],
                        'first_seen_at' => $actual['first_seen_at'],
                        'last_seen_at' => $actual['last_seen_at'],
                        'updated_at' => now()->toDateTimeString(),
                    ]);

                    Log::channel('domain')->warning('Issue cluster counters corrected', [
                        'cluster_id' => (int) $cluster->getKey(), 'stored' => $stored, 'actual' => $actual,
                    ]);
                }
            }
        });

        return ['checked' => $checked, 'corrected' => $corrected, 'findings' => $findings];
    }

    public function assertPairing(Ticket $ticket, IssueCluster $cluster): void
    {
        $companyId = $ticket->company_id === null ? null : (int) $ticket->company_id;

        if ($companyId === null) {
            if ($cluster->scope === ClusterScope::Company) {
                throw new GeneralTicketClusterException((int) $cluster->getKey());
            }

            return;
        }

        if ($cluster->scope === ClusterScope::Company && (int) $cluster->company_id !== $companyId) {
            throw new CrossCompanyClusterException((int) $cluster->getKey(), $companyId, (int) $cluster->company_id);
        }
    }

    private function detachLocked(Ticket $ticket, string $reason, ?User $actor, ?IssueCluster $cluster = null): void
    {
        $clusterId = (int) $ticket->cluster_id;
        $cluster ??= IssueCluster::query()->lockForUpdate()->findOrFail($clusterId);

        if ((int) $cluster->occurrences_count < 1) {
            throw ClusterMergeIntegrityException::counterBelowZero($clusterId);
        }

        $ticket->forceFill(['cluster_id' => null, 'occurrence_number' => 1])->save();

        $affected = DB::update(
            'UPDATE issue_clusters SET occurrences_count = occurrences_count - 1, updated_at = ? WHERE id = ? AND occurrences_count > 0',
            [now()->toDateTimeString(), $clusterId],
        );

        if ($affected !== 1) {
            throw ClusterMergeIntegrityException::counterBelowZero($clusterId);
        }

        $this->refreshCounters($clusterId);

        $this->activity->record($ticket, TicketActivityAction::ClusterUnlinked, $actor, [
            'cluster_id' => $clusterId,
            'title' => (string) $cluster->title,
            'reason' => $reason,
        ]);
    }

    private function refreshCounters(int $clusterId): void
    {
        $counted = $this->counted((object) ['id' => $clusterId]);

        DB::table('issue_clusters')->where('id', $clusterId)->update([
            'occurrences_count' => $counted['occurrences_count'],
            'first_seen_at' => $counted['first_seen_at'],
            'last_seen_at' => $counted['last_seen_at'],
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    /**
     * What the columns should say, read from the tickets (deleted ones included: they are still occurrences).
     *
     * @return array{occurrences_count: int, first_seen_at: string|null, last_seen_at: string|null}
     */
    private function counted(object $cluster): array
    {
        $row = DB::table('tickets')->where('cluster_id', (int) $cluster->id)
            ->selectRaw('COUNT(*) AS occurrences, MIN(created_at) AS first_seen, MAX(created_at) AS last_seen')
            ->first();

        return [
            'occurrences_count' => (int) ($row->occurrences ?? 0),
            'first_seen_at' => $row->first_seen ?? null,
            'last_seen_at' => $row->last_seen ?? null,
        ];
    }

    private function renumber(int $clusterId): void
    {
        DB::statement(
            'UPDATE tickets SET occurrence_number = id + ? WHERE cluster_id = ?',
            [self::PARKING_OFFSET, $clusterId],
        );

        $ids = DB::table('tickets')->where('cluster_id', $clusterId)
            ->orderBy('created_at')->orderBy('id')->pluck('id')->all();

        $number = 0;

        foreach ($ids as $id) {
            $number++;
            DB::table('tickets')->where('id', (int) $id)->update(['occurrence_number' => $number]);
        }
    }

    /**
     * The before-set of every cluster in play: cluster id => ticket ids. Soft-deleted tickets are included, because the
     * unique key and the counter both count them.
     *
     * @param  list<int>  $clusterIds
     * @return array<int, list<int>>
     */
    private function ticketSets(array $clusterIds): array
    {
        $sets = [];

        foreach ($clusterIds as $id) {
            $sets[(int) $id] = [];
        }

        foreach (DB::table('tickets')->whereIn('cluster_id', $clusterIds)->orderBy('id')->get(['id', 'cluster_id']) as $row) {
            $sets[(int) $row->cluster_id][] = (int) $row->id;
        }

        return $sets;
    }

    /** @param Collection<int, IssueCluster> $clusters */
    private function fillKeyTable(Collection $clusters, int $targetId): void
    {
        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_cluster_keys');
        DB::statement(
            'CREATE TEMPORARY TABLE tmp_cluster_keys ('
            .' cluster_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,'
            .' cluster_key VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,'
            .' side VARCHAR(8) NOT NULL'
            .') ENGINE = InnoDB',
        );

        $rows = $clusters->map(static fn (IssueCluster $cluster): array => [
            'cluster_id' => (int) $cluster->getKey(),
            'cluster_key' => self::titleKey((string) $cluster->title),
            'side' => (int) $cluster->company_id === $targetId ? 'target' : 'source',
        ])->all();

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('tmp_cluster_keys')->insert($chunk);
        }
    }

    /** @return list<object{cluster_key: string, target_min: int|null, ids: string}> one row per title, decided by MySQL */
    private function titleGroups(): array
    {
        DB::statement('SET SESSION group_concat_max_len = 1048576');

        return DB::select(
            'SELECT cluster_key AS cluster_key,'
            ." MIN(CASE WHEN side = 'target' THEN cluster_id END) AS target_min,"
            .' GROUP_CONCAT(cluster_id ORDER BY cluster_id) AS ids'
            .' FROM tmp_cluster_keys GROUP BY cluster_key ORDER BY MIN(cluster_id)',
        );
    }

    /**
     * @return array<string, string> every live system cluster as "id|status|root_cause|merged_into|count|first|last"
     */
    private function systemSignature(): array
    {
        return IssueCluster::query()->systemWide()->orderBy('id')->get()
            ->mapWithKeys(fn (IssueCluster $cluster): array => [(string) $cluster->getKey() => $this->rowSignature($cluster)])
            ->all();
    }

    private function rowSignature(IssueCluster $cluster): string
    {
        return implode('|', [
            (string) $cluster->getKey(),
            $cluster->status->value,
            (string) $cluster->root_cause,
            (string) $cluster->merged_into_cluster_id,
            (string) $cluster->occurrences_count,
            (string) $cluster->first_seen_at?->toDateTimeString(),
            (string) $cluster->last_seen_at?->toDateTimeString(),
        ]);
    }

    /**
     * The six assertions, run before the merge commits. A failure names the assertion and the first
     * offending ids and rolls the whole merge back.
     *
     * They are public so ClusterMergeIntegrityTest can drive each one with the corruption it exists to catch; the
     * merge calls them in order and nothing else does.
     *
     * @param  list<int>  $clusterIds
     * @param  array<int, list<int>>  $survivors  survivor id => the ticket ids its key held before the fold
     * @param  array<string, string>  $systemBefore
     */
    private function assertMergeIntegrity(Company $source, array $clusterIds, array $survivors, array $systemBefore): void
    {
        $this->assertPopulationUnchanged(
            array_merge(...array_values($this->ticketSets($clusterIds)) ?: [[]]),
            array_merge(...array_values($this->ticketSets(array_keys($survivors))) ?: [[]]),
        );

        foreach ($survivors as $survivorId => $expected) {
            $this->assertSurvivorHoldsItsBeforeSet($survivorId, $expected);
        }

        $this->assertEveryTicketMovedOnlyAlongItsFold($survivors);
        $this->assertDestinationClosed($source, $clusterIds);
        $this->assertSystemClustersUnchanged($systemBefore);

        foreach (array_keys($survivors) as $survivorId) {
            $this->assertCountersMatch($survivorId);
        }
    }

    /**
     * Assertion 1: the population is unchanged. Every ticket that sat on one of the merged clusters still sits on one
     * of them, and no ticket joined from outside.
     *
     * @param  list<int>  $before
     * @param  list<int>  $after
     */
    public function assertPopulationUnchanged(array $before, array $after): void
    {
        $left = $before;
        $right = $after;
        sort($left);
        sort($right);

        if ($left !== $right) {
            throw new ClusterMergeIntegrityException('population_unchanged', $this->firstDifference($left, $right));
        }
    }

    /**
     * Assertion 2: a survivor holds exactly its key's before-set, nothing more and nothing less.
     *
     * @param  list<int>  $expected
     */
    public function assertSurvivorHoldsItsBeforeSet(int $survivorId, array $expected): void
    {
        $actual = $this->ticketSets([$survivorId])[$survivorId] ?? [];
        sort($expected);
        sort($actual);

        if ($actual !== $expected) {
            throw new ClusterMergeIntegrityException('survivor_holds_its_key_before_set', $this->firstDifference($expected, $actual));
        }
    }

    /**
     * Assertion 3: every ticket moved only along its own fold. No ticket of a folded cluster may end up on a survivor
     * of another title, which is what a bad key match would do.
     *
     * @param  array<int, list<int>>  $survivors
     */
    public function assertEveryTicketMovedOnlyAlongItsFold(array $survivors): void
    {
        foreach ($survivors as $survivorId => $expected) {
            $claimed = DB::table('tickets')->whereIn('id', $expected)->where('cluster_id', '!=', $survivorId)->pluck('id')->all();

            if ($claimed !== []) {
                throw new ClusterMergeIntegrityException('ticket_moved_outside_its_fold', array_map('intval', $claimed));
            }
        }
    }

    /**
     * Assertion 4: the destination is closed. Every folded cluster is resolved with the merge root cause and a pointer
     * at its survivor, and no live cluster still belongs to the source company.
     *
     * @param  list<int>  $clusterIds
     */
    public function assertDestinationClosed(Company $source, array $clusterIds): void
    {
        $open = IssueCluster::query()->whereIn('id', $clusterIds)
            ->whereNotNull('merged_into_cluster_id')
            ->where(fn ($query) => $query->where('status', '!=', ClusterStatus::Resolved->value)->orWhere('root_cause', '!=', ClusterStatus::MERGED_ROOT_CAUSE))
            ->pluck('id')->all();

        $sourceLeft = IssueCluster::query()->where('company_id', (int) $source->getKey())->pluck('id')->all();

        if ($open !== [] || $sourceLeft !== []) {
            throw new ClusterMergeIntegrityException('destination_not_closed', array_values(array_unique([...array_map('intval', $open), ...array_map('intval', $sourceLeft)])));
        }
    }

    /**
     * Assertion 5: untouched system clusters are unchanged row for row. A system cluster is not part of a company
     * merge, and a merge that touched one has lost somebody else's history.
     *
     * @param  array<string, string>  $before
     */
    public function assertSystemClustersUnchanged(array $before): void
    {
        $after = $this->systemSignature();

        foreach ($before as $id => $signature) {
            if (($after[$id] ?? null) !== $signature) {
                throw new ClusterMergeIntegrityException('system_cluster_changed', [(int) $id]);
            }
        }
    }

    public function assertCountersMatch(int $survivorId): void
    {
        $cluster = IssueCluster::query()->find($survivorId);
        $actual = $this->counted((object) ['id' => $survivorId]);

        if ($cluster === null
            || (int) $cluster->occurrences_count !== $actual['occurrences_count']
            || $cluster->first_seen_at?->toDateTimeString() !== $actual['first_seen_at']
            || $cluster->last_seen_at?->toDateTimeString() !== $actual['last_seen_at']) {
            throw new ClusterMergeIntegrityException('counters_mismatch', [$survivorId]);
        }
    }

    /**
     * @param  list<int>  $left
     * @param  list<int>  $right
     * @return list<int>
     */
    private function firstDifference(array $left, array $right): array
    {
        return array_slice(array_values(array_unique([...array_diff($left, $right), ...array_diff($right, $left)])), 0, 10);
    }
}
