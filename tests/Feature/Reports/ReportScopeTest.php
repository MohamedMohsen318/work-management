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
use App\Services\Reports\ReportFilters;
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

        // a manager no longer counts every team either (only the owner does), so the wide number belongs to the owner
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

        // The ticket report never reads a team from the query string: ReportService scopes its rows to the viewer's own
        // team (R-01), so naming another team shows the member's own numbers and never the other team's.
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

    /**
     * The read-only client role is gone with the customer accounts (part A delivery note), so there is no role left
     * that reports refuse. What the old client test protected is now the scope: somebody from another team opens the
     * reports and sees their own team only, and an achievement report stays private to its owner and the owner.
     */
    public function test_another_teams_member_sees_only_their_own_team_and_no_one_elses_achievement(): void
    {
        // created before anybody signs in: a ticket the viewer created themselves is theirs to see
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

    /**
     * Export is not its own privilege any more: it mirrors the report's scope (UserPolicy::exportReports), so a member
     * may download exactly the rows they can already read. The old test asserted three 403s; the replacement asserts
     * the parity that replaced them.
     */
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
        // every remaining role searches their own team's work and nothing else: the other team finds the other task
        $this->assertSame(1, app(SearchService::class)->search('Probe', $this->makeUser(null, $this->mine))['tasks']['total']);
        $other = app(SearchService::class)->search('Probe', $this->makeUser(null, $this->theirs));
        $this->assertSame(['Probe foreign'], $other['tasks']['items']->pluck('title')->all());
        $this->assertSame(1, $other['sprints']['total'], 'their own team sprint is theirs; the other team one was out of reach above');
    }
}
