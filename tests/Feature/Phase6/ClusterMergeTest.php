<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\CompanyMerge;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Administration\CompanyService;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The cluster side of a company merge, one case per rule: the survivor, the title key, the fold, the
 * tickets, the counters, the ledger.
 *
 * Title equality is MySQL's answer, never PHP's: the merge groups the titles in a session temporary table whose key
 * column declares utf8mb4_0900_ai_ci, so case, accents and spacing fold and punctuation does not.
 */
class ClusterMergeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $this->team);
    }

    private function company(string $name): Company
    {
        return Company::factory()->create(['name' => $name]);
    }

    private function cluster(Company|string $company, string $title): IssueCluster
    {
        $scope = $company instanceof Company ? ClusterScope::Company : ClusterScope::System;

        return app(IssueClusterService::class)->create([
            'title' => $title,
            'scope' => $scope,
            'company_id' => $company instanceof Company ? $company->id : null,
        ], $this->owner);
    }

    private function ticket(Company $company, ?IssueCluster $cluster = null, array $attributes = []): Ticket
    {
        $ticket = Ticket::factory()->create($attributes + [
            'company_id' => $company->id,
            'team_id' => $this->team->id,
        ]);

        if ($cluster !== null) {
            app(IssueClusterService::class)->attach($ticket, $cluster, $this->owner);
        }

        return $ticket->refresh();
    }

    private function merge(Company $from, Company $into): Company
    {
        return app(CompanyService::class)->merge($from, $into, $this->owner);
    }

    public function test_the_survivor_is_the_lowest_id_on_the_destination_side(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $otherTarget = $this->cluster($target, 'Printer queue stalls');
        $sourceCluster = $this->cluster($source, 'Printer queue stalls');

        $this->merge($source, $target);

        $this->assertSame($survivor->id, min($survivor->id, $otherTarget->id), 'the fixture assumes the first cluster has the lower id');
        $this->assertNull($survivor->refresh()->merged_into_cluster_id);
        $this->assertSame($survivor->id, (int) $otherTarget->refresh()->merged_into_cluster_id);
        $this->assertSame($survivor->id, (int) $sourceCluster->refresh()->merged_into_cluster_id);
    }

    public function test_the_same_survivor_under_reversed_insertion_order(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $sourceCluster = $this->cluster($source, 'Printer queue stalls'); // created first, so it has the lower id
        $targetCluster = $this->cluster($target, 'Printer queue stalls');

        $this->assertLessThan($targetCluster->id, $sourceCluster->id);

        $this->merge($source, $target);

        $this->assertNull($targetCluster->refresh()->merged_into_cluster_id, 'the destination side wins even when its id is higher');
        $this->assertSame($targetCluster->id, (int) $sourceCluster->refresh()->merged_into_cluster_id);
    }

    public function test_several_identical_clusters_on_either_side_fold_into_one(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $first = $this->cluster($target, 'Mail relay times out');
        $second = $this->cluster($target, 'Mail relay times out');
        $third = $this->cluster($source, 'Mail relay times out');
        $fourth = $this->cluster($source, 'Mail relay times out');

        $this->merge($source, $target);

        $survivor = IssueCluster::query()->whereNull('merged_into_cluster_id')->where('title', 'Mail relay times out')->sole();

        $this->assertSame($first->id, $survivor->id);
        foreach ([$second, $third, $fourth] as $folded) {
            $this->assertSame($survivor->id, (int) $folded->refresh()->merged_into_cluster_id);
        }
    }

    public function test_a_title_on_one_side_only_does_not_collide(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $alpha = $this->cluster($source, 'Printer queue stalls');
        $beta = $this->cluster($target, 'Vendor invoice mismatch');

        $this->merge($source, $target);

        $this->assertNull($alpha->refresh()->merged_into_cluster_id);
        $this->assertNull($beta->refresh()->merged_into_cluster_id);
        $this->assertSame($target->id, (int) $alpha->company_id, 'the source cluster now belongs to the survivor company');
        $this->assertSame(0, (int) CompanyMerge::query()->sole()->clusters_moved);
    }

    public function test_case_accents_and_whitespace_fold_while_punctuation_does_not(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $targetCluster = $this->cluster($target, 'Café printer');
        $sourceCluster = $this->cluster($source, "CAFE\t printer");

        $punctuationTarget = $this->cluster($target, 'Printer queue stalls');
        $punctuationSource = $this->cluster($source, 'Printer queue stalls!');

        $this->merge($source, $target);

        $this->assertSame($targetCluster->id, (int) $sourceCluster->refresh()->merged_into_cluster_id, 'case, accents and spacing fold');
        $this->assertNull($punctuationTarget->refresh()->merged_into_cluster_id);
        $this->assertNull($punctuationSource->refresh()->merged_into_cluster_id, 'punctuation does not fold');
    }

    public function test_a_folded_cluster_closes_as_resolved_with_the_merge_root_cause(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');

        $this->merge($source, $target);

        $folded->refresh();

        $this->assertSame(ClusterStatus::Resolved, $folded->status);
        $this->assertSame('merged', $folded->root_cause);
        $this->assertSame($survivor->id, (int) $folded->merged_into_cluster_id);
        $this->assertSame(ClusterStatus::Open, $survivor->refresh()->status, 'the survivor keeps its own status');
    }

    public function test_every_ticket_follows_its_cluster_and_is_renumbered(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');
        $kept = $this->ticket($target, $survivor);
        $first = $this->ticket($source, $folded);
        $second = $this->ticket($source, $folded);

        $this->merge($source, $target);

        $this->assertSame($survivor->id, (int) $first->refresh()->cluster_id);
        $this->assertSame($survivor->id, (int) $second->refresh()->cluster_id);
        $this->assertSame([1, 2, 3], $survivor->refresh()->tickets()->pluck('occurrence_number')->all());
        $this->assertSame($kept->id, $survivor->tickets()->first()->id, 'renumbering keeps the creation order');
    }

    public function test_the_counters_are_recomputed_and_not_summed(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');
        $this->ticket($target, $survivor);
        $this->ticket($source, $folded);
        $this->ticket($source, $folded);

        // Both counters claim a number no ticket supports: the merge must recount, not add them up.
        IssueCluster::query()->whereKey([$survivor->id, $folded->id])->update(['occurrences_count' => 50]);

        $this->merge($source, $target);

        $this->assertSame(3, $survivor->refresh()->occurrences_count);
        $this->assertSame(3, $survivor->tickets()->count());
    }

    public function test_a_ticket_with_no_cluster_gets_none(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $this->cluster($target, 'Printer queue stalls');
        $loose = $this->ticket($source);

        $this->merge($source, $target);

        $this->assertNull($loose->refresh()->cluster_id);
        $this->assertSame($target->id, (int) $loose->company_id);
    }

    public function test_a_system_cluster_is_untouched(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $system = $this->cluster('system', 'Mail relay times out');
        $systemTicket = $this->ticket($source, $system);

        $before = $system->fresh()->getAttributes();

        $this->merge($source, $target);

        $this->assertSame($before, $system->fresh()->getAttributes(), 'a system cluster is not part of a company merge');
        $this->assertSame($system->id, (int) $systemTicket->refresh()->cluster_id);
    }

    public function test_no_ticket_status_changes(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');
        $open = $this->ticket($source, $folded);
        $resolved = $this->ticket($source, $folded, ['status' => TicketStatus::Resolved, 'resolution_result' => 'fixed', 'resolution_summary' => 'Patched.', 'resolved_at' => now()]);
        $this->ticket($target, $survivor);

        $this->merge($source, $target);

        $this->assertSame(TicketStatus::Open, $open->refresh()->status);
        $this->assertSame(TicketStatus::Resolved, $resolved->refresh()->status);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');
        $this->ticket($source, $folded);

        $this->merge($source, $target);
        $after = $survivor->fresh()->getAttributes();

        $again = app(IssueClusterService::class)->mergeForCompany($source->fresh(), $target->fresh(), $this->owner);

        $this->assertSame($after, $survivor->fresh()->getAttributes());
        $this->assertSame(1, $again, 'the fold is still the one fold');
        $this->assertSame($survivor->id, (int) $folded->refresh()->merged_into_cluster_id);
    }

    public function test_the_merge_ledger_records_the_clusters_that_actually_moved(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $this->cluster($target, 'Printer queue stalls');
        $this->cluster($source, 'Printer queue stalls');
        $this->cluster($source, 'Printer queue stalls');
        $this->cluster($source, 'Only on the source side');

        $this->merge($source, $target);

        $merge = CompanyMerge::query()->sole();

        $this->assertSame(2, $merge->clusters_moved, 'two clusters folded; the source-only title moved but folded into nothing');
        $this->assertSame(0, $merge->tickets_moved);
    }
}
