<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\IssueClusterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A system-wide cluster holds tickets from several companies at once (paper 4.8.1), and those tickets stay company
 * tickets in every list, filter and report: a ticket's kind comes from its company and a cluster's scope is a separate
 * fact.
 */
class SystemWideClusterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private IssueCluster $cluster;

    private Company $acme;

    private Company $globex;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $team);
        $this->acme = Company::factory()->create(['name' => 'Acme']);
        $this->globex = Company::factory()->create(['name' => 'Globex']);
        $this->cluster = app(IssueClusterService::class)->create([
            'title' => 'Mail relay times out', 'scope' => ClusterScope::System,
        ], $this->owner);
    }

    private function ticket(Company $company, string $title): Ticket
    {
        return Ticket::factory()->create([
            'company_id' => $company->id,
            'team_id' => $this->owner->team_id,
            'title' => $title,
        ]);
    }

    public function test_one_system_cluster_holds_tickets_from_two_companies(): void
    {
        $acme = $this->ticket($this->acme, 'Mail relay down at Acme');
        $globex = $this->ticket($this->globex, 'Mail relay down at Globex');
        $service = app(IssueClusterService::class);

        $service->attach($acme, $this->cluster, $this->owner);
        $service->attach($globex, $this->cluster, $this->owner);

        $this->assertSame(2, $this->cluster->refresh()->occurrences_count);
        $this->assertSame(2, $this->cluster->tickets()->count());
        $this->assertSame([$acme->id, $globex->id], $this->cluster->tickets()->pluck('id')->all());
    }

    public function test_the_tickets_stay_company_tickets_in_every_list_and_filter(): void
    {
        $acme = $this->ticket($this->acme, 'Mail relay down at Acme');
        app(IssueClusterService::class)->attach($acme, $this->cluster, $this->owner);

        $this->assertSame('company', $acme->refresh()->kind);
        $this->assertSame($this->acme->id, (int) $acme->company_id);

        $this->actingAs($this->owner)
            ->get(route('tickets.index', ['company' => 'Acme']))
            ->assertOk()
            ->assertSee('Mail relay down at Acme');

        $this->actingAs($this->owner)
            ->get(route('tickets.index', ['company' => Ticket::NO_COMPANY_FILTER]))
            ->assertOk()
            ->assertDontSee('Mail relay down at Acme');
    }

    public function test_a_system_cluster_names_no_company_and_the_database_says_so(): void
    {
        $this->assertSame(ClusterScope::System, $this->cluster->scope);
        $this->assertNull($this->cluster->company_id);
    }

    public function test_the_cluster_page_shows_both_companies(): void
    {
        $service = app(IssueClusterService::class);
        $service->attach($this->ticket($this->acme, 'Mail relay down at Acme'), $this->cluster, $this->owner);
        $service->attach($this->ticket($this->globex, 'Mail relay down at Globex'), $this->cluster, $this->owner);

        $this->actingAs($this->owner)
            ->get(route('clusters.show', $this->cluster))
            ->assertOk()
            ->assertSee('Acme')
            ->assertSee('Globex')
            ->assertSee('Mail relay times out');
    }
}
