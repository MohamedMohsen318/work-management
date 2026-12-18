<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Enums\TicketStatus;
use App\Services\Rules\GeneralTicketClusterException;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tech\Tickets\IssueClusterService;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A general ticket (no company) is a real case, not a gap: it may sit on a system cluster and on no
 * company cluster, and a ticket whose company changes is re-validated against the cluster it sits on.
 */
class GeneralTicketClusterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $acme;

    private Company $globex;

    private IssueCluster $systemCluster;

    private IssueCluster $acmeCluster;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $team);
        $this->acme = Company::factory()->create(['name' => 'Acme']);
        $this->globex = Company::factory()->create(['name' => 'Globex']);

        $service = app(IssueClusterService::class);
        $this->systemCluster = $service->create(['title' => 'Mail relay times out', 'scope' => ClusterScope::System], $this->owner);
        $this->acmeCluster = $service->create(['title' => 'Acme printer', 'scope' => ClusterScope::Company, 'company_id' => $this->acme->id], $this->owner);
    }

    private function generalTicket(): Ticket
    {
        return Ticket::factory()->create(['company_id' => null, 'team_id' => $this->owner->team_id]);
    }

    public function test_a_general_ticket_joins_a_system_cluster(): void
    {
        $ticket = $this->generalTicket();

        app(IssueClusterService::class)->attach($ticket, $this->systemCluster, $this->owner);

        $this->assertSame($this->systemCluster->id, (int) $ticket->refresh()->cluster_id);
        $this->assertSame(1, (int) $ticket->occurrence_number);
    }

    public function test_a_general_ticket_that_gains_a_company_while_on_a_system_cluster_stays_valid(): void
    {
        $ticket = $this->generalTicket();
        app(IssueClusterService::class)->attach($ticket, $this->systemCluster, $this->owner);

        $this->actingAs($this->owner)
            ->patch(route('tickets.update', $ticket), ['company_id' => $this->acme->id])
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertSame($this->acme->id, (int) $ticket->company_id);
        $this->assertSame($this->systemCluster->id, (int) $ticket->cluster_id, 'a system cluster accepts every kind of ticket');
    }

    public function test_a_company_ticket_that_loses_its_company_leaves_a_company_cluster(): void
    {
        $ticket = Ticket::factory()->create(['company_id' => $this->acme->id, 'team_id' => $this->owner->team_id]);
        app(IssueClusterService::class)->attach($ticket, $this->acmeCluster, $this->owner);

        $this->actingAs($this->owner)
            ->patch(route('tickets.update', $ticket), ['company_id' => ''])
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertNull($ticket->company_id);
        $this->assertNull($ticket->cluster_id);
        $this->assertSame(0, $this->acmeCluster->refresh()->occurrences_count);

        $row = $ticket->activities()->where('action', 'cluster_unlinked')->firstOrFail();
        $this->assertSame('company_removed', $row->meta['reason']);
    }

    public function test_a_company_ticket_that_moves_to_another_company_leaves_the_first_cluster(): void
    {
        $ticket = Ticket::factory()->create(['company_id' => $this->acme->id, 'team_id' => $this->owner->team_id]);
        app(IssueClusterService::class)->attach($ticket, $this->acmeCluster, $this->owner);

        $this->actingAs($this->owner)
            ->patch(route('tickets.update', $ticket), ['company_id' => $this->globex->id])
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertSame($this->globex->id, (int) $ticket->company_id);
        $this->assertNull($ticket->cluster_id, 'joining the second company cluster is a separate action');

        $row = $ticket->activities()->where('action', 'cluster_unlinked')->firstOrFail();
        $this->assertSame('company_changed', $row->meta['reason']);
    }

    public function test_a_general_ticket_is_refused_a_company_cluster_by_the_service(): void
    {
        $this->expectException(GeneralTicketClusterException::class);

        app(IssueClusterService::class)->attach($this->generalTicket(), $this->acmeCluster, $this->owner);
    }

    public function test_a_resolved_general_ticket_keeps_its_cluster(): void
    {
        $ticket = $this->generalTicket();
        app(IssueClusterService::class)->attach($ticket, $this->systemCluster, $this->owner);

        app(TicketService::class)->changeStatus($ticket->refresh(), TicketStatus::OnHold, $this->owner);

        $this->assertSame($this->systemCluster->id, (int) $ticket->refresh()->cluster_id);
    }
}
