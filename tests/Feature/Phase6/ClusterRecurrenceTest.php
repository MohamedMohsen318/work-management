<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\IssueClusterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A recurring problem is a cluster (paper 4.8.1): the second occurrence links the new ticket to the existing cluster,
 * the counter increments, last_seen_at moves, and the cluster page lists every ticket in it.
 */
class ClusterRecurrenceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $operations;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $this->operations);
        $this->company = Company::factory()->create(['name' => 'Acme Co']);
    }

    private function service(): IssueClusterService
    {
        return app(IssueClusterService::class);
    }

    private function cluster(array $attributes = []): IssueCluster
    {
        return $this->service()->create($attributes + [
            'title' => 'Printer queue stalls every Monday',
            'scope' => ClusterScope::Company,
            'company_id' => $this->company->id,
        ], $this->owner);
    }

    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'team_id' => $this->operations->id,
            'company_id' => $this->company->id,
        ]);
    }

    public function test_the_first_ticket_is_occurrence_one_and_each_link_counts(): void
    {
        $cluster = $this->cluster();
        $first = $this->ticket();
        $second = $this->ticket();

        $this->service()->attach($first, $cluster, $this->owner);
        $this->service()->attach($second, $cluster, $this->owner);

        $this->assertSame(1, (int) $first->refresh()->occurrence_number);
        $this->assertSame(2, (int) $second->refresh()->occurrence_number);
        $this->assertSame($cluster->id, (int) $first->cluster_id);
        $this->assertSame(2, $cluster->refresh()->occurrences_count);
    }

    public function test_last_seen_moves_and_first_seen_stays(): void
    {
        $cluster = $this->cluster();
        $old = $this->ticket(['created_at' => now()->subDays(10)]);
        $new = $this->ticket(['created_at' => now()->subHour()]);

        $this->service()->attach($old, $cluster, $this->owner);
        $cluster->refresh();
        $firstSeen = $cluster->first_seen_at?->toDateTimeString();

        $this->service()->attach($new, $cluster, $this->owner);
        $cluster->refresh();

        $this->assertSame($old->created_at->toDateTimeString(), $firstSeen);
        $this->assertSame($old->created_at->toDateTimeString(), $cluster->first_seen_at?->toDateTimeString());
        $this->assertSame($new->created_at->toDateTimeString(), $cluster->last_seen_at?->toDateTimeString());
    }

    public function test_linking_the_same_ticket_twice_changes_nothing(): void
    {
        $cluster = $this->cluster();
        $ticket = $this->ticket();

        $this->service()->attach($ticket, $cluster, $this->owner);
        $this->service()->attach($ticket->refresh(), $cluster->refresh(), $this->owner);

        $this->assertSame(1, (int) $ticket->refresh()->occurrence_number);
        $this->assertSame(1, $cluster->refresh()->occurrences_count);
    }

    public function test_unlinking_decrements_the_counter_and_clears_the_ticket(): void
    {
        $cluster = $this->cluster();
        $first = $this->ticket();
        $second = $this->ticket();

        $this->service()->attach($first, $cluster, $this->owner);
        $this->service()->attach($second, $cluster, $this->owner);
        $this->service()->unlink($second->refresh(), 'manual', $this->owner);

        $this->assertNull($second->refresh()->cluster_id);
        $this->assertSame(1, (int) $second->occurrence_number);
        $this->assertSame(1, $cluster->refresh()->occurrences_count);
        $this->assertSame($first->id, (int) $cluster->tickets()->sole()->id);
    }

    public function test_each_link_and_unlink_writes_its_activity_row(): void
    {
        $cluster = $this->cluster();
        $ticket = $this->ticket();

        $this->service()->attach($ticket, $cluster, $this->owner);
        $this->service()->unlink($ticket->refresh(), 'manual', $this->owner);

        $actions = $ticket->activities()->pluck('action')->map(fn ($action) => $action->value)->all();

        $this->assertContains('cluster_linked', $actions);
        $this->assertContains('cluster_unlinked', $actions);

        $linked = $ticket->activities()->where('action', 'cluster_linked')->firstOrFail();
        $this->assertSame($cluster->id, (int) $linked->meta['cluster_id']);
        $this->assertSame(1, (int) $linked->meta['occurrence_number']);
    }

    public function test_the_cluster_page_lists_its_tickets_with_dates_and_companies(): void
    {
        $cluster = $this->cluster();
        $ticket = $this->ticket(['title' => 'Queue stalls again']);
        $this->service()->attach($ticket, $cluster, $this->owner);

        $this->actingAs($this->owner)
            ->get(route('clusters.show', $cluster))
            ->assertOk()
            ->assertSee('Printer queue stalls every Monday')
            ->assertSee($ticket->reference)
            ->assertSee('Acme Co')
            ->assertSee($ticket->created_at->format('Y-m-d'));
    }

    public function test_a_ticket_is_attached_and_detached_from_the_cluster_screen(): void
    {
        $cluster = $this->cluster();
        $ticket = $this->ticket();

        $this->actingAs($this->owner)
            ->post(route('clusters.attach', $cluster), ['reference' => $ticket->reference])
            ->assertSessionHasNoErrors();

        $this->assertSame($cluster->id, (int) $ticket->refresh()->cluster_id);

        $this->actingAs($this->owner)
            ->delete(route('clusters.detach', [$cluster, $ticket]))
            ->assertSessionHasNoErrors();

        $this->assertNull($ticket->refresh()->cluster_id);
    }

    public function test_closing_a_cluster_never_touches_a_ticket(): void
    {
        $cluster = $this->cluster();
        $ticket = $this->ticket();
        $this->service()->attach($ticket, $cluster, $this->owner);

        $this->actingAs($this->owner)
            ->post(route('clusters.close', $cluster), ['status' => ClusterStatus::Resolved->value])
            ->assertSessionHasNoErrors();

        $this->assertSame(ClusterStatus::Resolved, $cluster->refresh()->status);
        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status, 'a resolved cluster holding open tickets is a normal state');
        $this->assertSame($cluster->id, (int) $ticket->cluster_id);
    }

    public function test_reconcile_reports_and_corrects_a_counter_written_by_hand(): void
    {
        $cluster = $this->cluster();
        $this->service()->attach($this->ticket(), $cluster, $this->owner);
        $this->service()->attach($this->ticket(), $cluster, $this->owner);

        DB::table('issue_clusters')->where('id', $cluster->id)->update(['occurrences_count' => 9, 'last_seen_at' => null]);

        $result = $this->service()->reconcile();

        $this->assertGreaterThanOrEqual(2, count($result['findings']));
        $this->assertSame(2, $cluster->refresh()->occurrences_count);
        $this->assertNotNull($cluster->last_seen_at);
    }

    public function test_the_reconcile_command_reports_what_it_corrected(): void
    {
        $cluster = $this->cluster();
        $this->service()->attach($this->ticket(), $cluster, $this->owner);
        DB::table('issue_clusters')->where('id', $cluster->id)->update(['occurrences_count' => 4]);

        $this->artisan('clusters:reconcile')
            ->expectsOutputToContain('occurrences_count')
            ->expectsOutputToContain('Checked 1 cluster(s)')
            ->assertSuccessful();

        $this->assertSame(1, $cluster->refresh()->occurrences_count);
    }
}
