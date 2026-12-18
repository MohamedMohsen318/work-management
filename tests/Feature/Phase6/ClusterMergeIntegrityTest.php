<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Models\Company;
use App\Models\CompanyMerge;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\Administration\CompanyService;
use App\Services\Rules\ClusterMergeIntegrityException;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The six integrity assertions of a company merge, one case each with the corruption it exists to catch,
 * plus the proof that a failure rolls the whole merge back.
 */
class ClusterMergeIntegrityTest extends TestCase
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

    private function service(): IssueClusterService
    {
        return app(IssueClusterService::class);
    }

    private function company(string $name): Company
    {
        return Company::factory()->create(['name' => $name]);
    }

    private function cluster(Company $company, string $title): IssueCluster
    {
        return $this->service()->create(['title' => $title, 'scope' => ClusterScope::Company, 'company_id' => $company->id], $this->owner);
    }

    private function ticket(Company $company, IssueCluster $cluster): Ticket
    {
        $ticket = Ticket::factory()->create(['company_id' => $company->id, 'team_id' => $this->team->id]);
        $this->service()->attach($ticket, $cluster, $this->owner);

        return $ticket->refresh();
    }

    /** @param list<int> $before @param list<int> $after */
    private function assertAssertionFails(string $expected, callable $call): void
    {
        try {
            $call();
            $this->fail('The assertion '.$expected.' did not fire.');
        } catch (ClusterMergeIntegrityException $e) {
            $this->assertSame($expected, $e->assertion);
        }
    }

    public function test_assertion_one_catches_a_ticket_that_left_the_population(): void
    {
        // The corruption: one ticket of the merged clusters is no longer on any of them.
        $this->assertAssertionFails('population_unchanged', fn () => $this->service()->assertPopulationUnchanged([1, 2, 3], [1, 2]));
        $this->assertAssertionFails('population_unchanged', fn () => $this->service()->assertPopulationUnchanged([1, 2], [1, 2, 4]));

        $this->service()->assertPopulationUnchanged([3, 1, 2], [2, 3, 1]);
    }

    public function test_assertion_two_catches_a_survivor_that_lost_or_gained_a_ticket(): void
    {
        $company = $this->company('Acme Co');
        $cluster = $this->cluster($company, 'Printer queue stalls');
        $ticket = $this->ticket($company, $cluster);

        $this->assertAssertionFails('survivor_holds_its_key_before_set', fn () => $this->service()->assertSurvivorHoldsItsBeforeSet((int) $cluster->id, []));
        $this->assertAssertionFails('survivor_holds_its_key_before_set', fn () => $this->service()->assertSurvivorHoldsItsBeforeSet((int) $cluster->id, [$ticket->id, 999999]));

        $this->service()->assertSurvivorHoldsItsBeforeSet((int) $cluster->id, [$ticket->id]);
    }

    public function test_assertion_three_catches_a_ticket_that_moved_along_another_fold(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $other = $this->cluster($target, 'Mail relay times out');
        $ticket = $this->ticket($target, $other);

        $this->assertAssertionFails('ticket_moved_outside_its_fold', fn () => $this->service()->assertEveryTicketMovedOnlyAlongItsFold([
            (int) $survivor->id => [$ticket->id],
        ]));

        $this->service()->assertEveryTicketMovedOnlyAlongItsFold([(int) $other->id => [$ticket->id]]);
    }

    public function test_assertion_four_catches_a_cluster_that_stayed_open_or_stayed_with_the_source(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');

        app(CompanyService::class)->merge($source, $target, $this->owner);

        $this->service()->assertDestinationClosed($source->fresh(), [(int) $survivor->id, (int) $folded->id]);

        // The corruption: the folded cluster was re-opened by hand after the merge.
        DB::table('issue_clusters')->where('id', $folded->id)->update(['status' => ClusterStatus::Open->value]);

        $this->assertAssertionFails('destination_not_closed', fn () => $this->service()->assertDestinationClosed($source->fresh(), [(int) $survivor->id, (int) $folded->id]));
    }

    public function test_assertion_five_catches_a_system_cluster_that_changed(): void
    {
        $system = $this->service()->create(['title' => 'Mail relay times out', 'scope' => ClusterScope::System], $this->owner);

        // The signature the merge takes before it starts: id, status, root cause, survivor pointer, counter, watermarks.
        $before = [(string) $system->id => implode('|', [
            (string) $system->id, $system->status->value, '', '', '0', '', '',
        ])];

        $this->service()->assertSystemClustersUnchanged($before);

        // The corruption: somebody edited the system cluster while the merge ran.
        DB::table('issue_clusters')->where('id', $system->id)->update(['root_cause' => 'somebody edited it']);

        $this->assertAssertionFails('system_cluster_changed', fn () => $this->service()->assertSystemClustersUnchanged($before));
    }

    public function test_assertion_six_catches_a_counter_that_is_not_the_count(): void
    {
        $company = $this->company('Acme Co');
        $cluster = $this->cluster($company, 'Printer queue stalls');
        $this->ticket($company, $cluster);

        $this->service()->assertCountersMatch((int) $cluster->id);

        DB::table('issue_clusters')->where('id', $cluster->id)->update(['occurrences_count' => 7]);

        $this->assertAssertionFails('counters_mismatch', fn () => $this->service()->assertCountersMatch((int) $cluster->id));
    }

    public function test_a_failure_rolls_the_whole_merge_back(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');
        $survivor = $this->cluster($target, 'Printer queue stalls');
        $folded = $this->cluster($source, 'Printer queue stalls');
        $ticket = $this->ticket($source, $folded);

        $failing = new class(app(ActivityRecorder::class)) extends IssueClusterService
        {
            public function assertCountersMatch(int $survivorId): void
            {
                throw new ClusterMergeIntegrityException('counters_mismatch', [$survivorId]);
            }
        };

        $this->app->instance(IssueClusterService::class, $failing);

        try {
            app(CompanyService::class)->merge($source, $target, $this->owner);
            $this->fail('The merge committed although an assertion failed.');
        } catch (ClusterMergeIntegrityException $e) {
            $this->assertSame('counters_mismatch', $e->assertion);
        }

        $this->assertNull($source->fresh()->deleted_at, 'the source company is still live');
        $this->assertSame($source->id, (int) $ticket->refresh()->company_id, 'the ticket did not move');
        $this->assertSame($folded->id, (int) $ticket->cluster_id, 'the ticket is still on its own cluster');
        $this->assertNull($folded->fresh()->merged_into_cluster_id);
        $this->assertSame(0, CompanyMerge::query()->count(), 'no ledger row was written');
        $this->assertSame(ClusterStatus::Open, $survivor->fresh()->status);
    }

    public function test_a_three_title_merge_lands_whole(): void
    {
        $source = $this->company('Acme Co');
        $target = $this->company('Acme Corporation');

        $printer = $this->cluster($target, 'Printer queue stalls');
        $printerSource = $this->cluster($source, 'PRINTER queue stalls');
        $mail = $this->cluster($target, 'Mail relay times out');
        $mailSource = $this->cluster($source, 'Mail relay times out');
        $onlySource = $this->cluster($source, 'Vendor invoice mismatch');

        $first = $this->ticket($source, $printerSource);
        $second = $this->ticket($source, $mailSource);
        $third = $this->ticket($source, $onlySource);

        app(CompanyService::class)->merge($source, $target, $this->owner);

        $this->assertSame($printer->id, (int) $printerSource->refresh()->merged_into_cluster_id);
        $this->assertSame($mail->id, (int) $mailSource->refresh()->merged_into_cluster_id);
        $this->assertNull($onlySource->refresh()->merged_into_cluster_id, 'a title on one side only moves and folds into nothing');

        $this->assertSame($printer->id, (int) $first->refresh()->cluster_id);
        $this->assertSame($mail->id, (int) $second->refresh()->cluster_id);
        $this->assertSame($onlySource->id, (int) $third->refresh()->cluster_id);

        $this->assertSame(2, CompanyMerge::query()->sole()->clusters_moved);
        $this->assertSame(1, $printer->refresh()->occurrences_count);
        $this->assertSame(1, $mail->refresh()->occurrences_count);
        $this->assertSame(1, $onlySource->refresh()->occurrences_count);
    }
}
