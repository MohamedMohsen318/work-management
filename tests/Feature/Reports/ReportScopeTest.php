<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\ReportService;
use App\Services\SearchService;
use App\Support\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-05: a member's reports hold their own team only, a client has none, and only managers export. */
class ReportScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $mine;

    private Team $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mine = Team::factory()->create(['name' => 'Alpha squad']);
        $this->theirs = Team::factory()->create(['name' => 'Omega squad']);
    }

    public function test_the_ticket_report_counts_only_the_members_team(): void
    {
        Ticket::factory()->create(['team_id' => $this->mine->id]);
        Ticket::factory()->count(3)->create(['team_id' => $this->theirs->id]);
        $this->signIn(null, $this->mine);

        $response = $this->get(route('reports.tickets'))->assertOk();

        $this->assertSame(1, $response->viewData('report')['kpis']['created']['value']);
        $this->assertSame(1, $response->viewData('report')['kpis']['pending']['value']);
        $this->assertSame([$this->mine->id], $response->viewData('teams')->pluck('id')->all());

        $this->signIn('projectManager', $this->mine);
        $this->assertSame(4, $this->get(route('reports.tickets'))->viewData('report')['kpis']['created']['value']);
    }

    public function test_the_task_report_counts_only_the_members_team(): void
    {
        Task::factory()->create(['team_id' => $this->mine->id]);
        Task::factory()->count(2)->create(['team_id' => $this->theirs->id]);
        $this->signIn(null, $this->mine);

        $this->assertSame(1, $this->get(route('reports.tasks'))->assertOk()->viewData('report')['kpis']['created']['value']);
    }

    public function test_the_sprint_report_picks_and_lists_only_the_members_sprints(): void
    {
        $own = Sprint::factory()->completed()->create(['team_id' => $this->mine->id]);
        Sprint::factory()->active()->create(['team_id' => $this->theirs->id]);
        $this->signIn(null, $this->mine);

        $response = $this->get(route('reports.sprints'))->assertOk();

        $this->assertSame($own->id, $response->viewData('report')['sprint']->id);
        $this->assertSame([$own->id], $response->viewData('sprintOptions')->pluck('id')->all());
    }

    public function test_asking_for_another_teams_data_answers_404(): void
    {
        $own = Sprint::factory()->active()->create(['team_id' => $this->mine->id]);
        $other = Sprint::factory()->active()->create(['team_id' => $this->theirs->id]);
        $this->signIn(null, $this->mine);

        foreach (['reports.tickets', 'reports.tasks', 'reports.sprints'] as $route) {
            $this->get(route($route, ['team_id' => $this->theirs->id]))->assertNotFound();
        }
        $this->get(route('reports.tasks', ['sprint_id' => $other->id]))->assertNotFound();
        $this->get(route('reports.sprints', ['sprint_id' => $other->id]))->assertNotFound();
        $this->get(route('reports.sprints', ['sprint_id' => $own->id, 'compare_sprint_id' => $other->id]))->assertNotFound();
        $this->get(route('reports.sprints', ['sprint_id' => $own->id, 'team_id' => $this->mine->id]))->assertOk();
    }

    public function test_a_member_without_a_team_sees_no_numbers(): void
    {
        Ticket::factory()->create(['team_id' => $this->mine->id]);
        $this->actingAs($this->makeUser(null, null, ['team_id' => null]));

        $this->assertSame(0, $this->get(route('reports.tickets'))->assertOk()->viewData('report')['kpis']['created']['value']);
    }

    public function test_clients_get_403_on_reports_and_on_their_own_achievement_export(): void
    {
        $client = $this->signIn('stakeholder');

        foreach (['reports.tickets', 'reports.tasks', 'reports.sprints'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('reports.achievement.export', [$client, 'pdf']))->assertForbidden();
        $this->get(route('employees.work', $client))->assertForbidden();

        $ticket = Ticket::factory()->create(['title' => 'Hidden from the client']);
        $client->assignedTickets()->attach($ticket->id);
        $this->get(route('profile.edit'))->assertOk()
            ->assertDontSee('Hidden from the client')
            ->assertDontSee('/reports/achievement/', false);
    }

    public function test_members_cannot_export_and_are_not_offered_the_buttons(): void
    {
        $this->signIn(null, $this->mine);

        $this->get(route('reports.tickets.export'))->assertForbidden();
        $this->get(route('reports.tickets.export.file', 'pdf'))->assertForbidden();
        $this->get(route('reports.tickets.export.file', 'xlsx'))->assertForbidden();
        $this->get(route('reports.tickets'))->assertOk()->assertDontSee(route('reports.tickets.export'), false);
    }

    public function test_drafts_are_not_counted_as_created_tickets(): void
    {
        Ticket::factory()->create();
        Ticket::factory()->create(['status' => TicketStatus::Draft]);

        $report = app(ReportService::class)->tickets(ReportFilters::fromArray([]));

        $this->assertSame(1, $report['kpis']['created']['value']);
        $this->assertSame(1, $report['status_distribution']['total']);
    }

    public function test_search_finds_only_the_tasks_and_sprints_the_person_may_see(): void
    {
        Task::factory()->status(TaskStatus::ToDo)->create(['title' => 'Probe own', 'team_id' => $this->mine->id]);
        Task::factory()->create(['title' => 'Probe foreign', 'team_id' => $this->theirs->id]);
        Sprint::factory()->create(['name' => 'Probe sprint', 'team_id' => $this->theirs->id]);

        $result = app(SearchService::class)->search('Probe', $this->makeUser(null, $this->mine));

        $this->assertSame(['Probe own'], $result['tasks']['items']->pluck('title')->all());
        $this->assertSame(0, $result['sprints']['total']);
        $this->assertSame(0, app(SearchService::class)->search('Probe', $this->makeUser('stakeholder', $this->mine))['tasks']['total']);
    }
}
