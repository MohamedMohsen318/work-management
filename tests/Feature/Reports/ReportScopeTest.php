<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\Reports\ReportFilters;
use App\Services\ReportService;
use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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
        $this->assertSame(1, $this->get(route('reports.tickets'))->viewData('report')['kpis']['created']['value']);

        $this->signIn('owner', $this->mine);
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

        $tickets = $this->get(route('reports.tickets', ['team_id' => $this->theirs->id]))->assertOk();
        $this->assertSame([$this->mine->id], $tickets->viewData('teams')->pluck('id')->all());

        foreach (['reports.tasks', 'reports.sprints'] as $route) {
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

    public function test_another_teams_member_sees_only_their_own_team_and_no_one_elses_achievement(): void
    {

        Ticket::factory()->create(['title' => 'Hidden from the other team', 'team_id' => $this->mine->id]);
        $outsider = $this->signIn('outsider', $this->theirs);

        foreach (['reports.tickets', 'reports.tasks', 'reports.sprints'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Hidden from the other team');
        }
        $this->get(route('reports.sprints'))->assertOk();

        $stranger = $this->makeUser('operationsMember', $this->mine);
        $this->get(route('reports.achievement.export', [$stranger, 'pdf']))->assertForbidden();
        $this->get(route('reports.achievement.export', [$outsider, 'pdf']))->assertOk();
        $this->get(route('employees.work', $stranger))->assertForbidden();
    }

    public function test_a_member_exports_the_same_rows_they_can_read(): void
    {
        $this->signIn(null, $this->mine);
        Ticket::factory()->create(['title' => 'Mine to export', 'team_id' => $this->mine->id]);
        Ticket::factory()->create(['title' => 'Not mine to export', 'team_id' => $this->theirs->id]);

        $csv = $this->get(route('reports.tickets.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Mine to export', $csv);
        $this->assertStringNotContainsString('Not mine to export', $csv);
        $this->get(route('reports.tickets.export.file', 'pdf'))->assertOk();
        $this->get(route('reports.tickets.export.file', 'xlsx'))->assertOk();
        $this->get(route('reports.tickets'))->assertOk()->assertSee(route('reports.tickets.export'), false);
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

        $this->assertSame(1, app(SearchService::class)->search('Probe', $this->makeUser(null, $this->mine))['tasks']['total']);
        $other = app(SearchService::class)->search('Probe', $this->makeUser(null, $this->theirs));
        $this->assertSame(['Probe foreign'], $other['tasks']['items']->pluck('title')->all());
        $this->assertSame(1, $other['sprints']['total'], 'their own team sprint is theirs; the other team one was out of reach above');
    }
}
