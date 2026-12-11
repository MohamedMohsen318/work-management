<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Models\ReportExport;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssigneeFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_assignee_filter_applies_to_all_three_ticket_exports(): void
    {
        $user = $this->signIn('projectManager');
        $mine = Ticket::factory()->create(['title' => 'Assigned ticket']);
        Ticket::factory()->create(['title' => 'Unassigned ticket']);
        $user->assignedTickets()->attach($mine->id);

        $csv = $this->get(route('reports.tickets.export', ['assignee_id' => $user->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Assigned ticket', $csv);
        $this->assertStringNotContainsString('Unassigned ticket', $csv);

        foreach (['pdf', 'xlsx'] as $format) {
            $this->get(route('reports.tickets.export.file', ['format' => $format, 'assignee_id' => $user->id]))->assertOk();
        }

        $this->assertSame([1, 1], ReportExport::query()->orderBy('id')->pluck('row_count')->map(fn ($n) => (int) $n)->all());
    }

    public function test_the_sprint_report_is_limited_to_the_chosen_assignee(): void
    {
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $me = $this->signIn(null, $team);
        $other = $this->makeUser(null, $team);
        $in = ['team_id' => $team->id, 'sprint_id' => $sprint->id];

        $done = Task::factory()->status(TaskStatus::Completed)->create($in);
        $todo = Task::factory()->create($in);
        $moved = Task::factory()->create(['team_id' => $team->id, 'carried_over_from_sprint_id' => $sprint->id]);
        $theirs = Task::factory()->status(TaskStatus::Completed)->create($in);

        $me->assignedTasks()->attach([$done->id, $todo->id, $moved->id]);
        $other->assignedTasks()->attach([$done->id, $theirs->id]);

        $report = $this->get(route('reports.sprints', ['sprint_id' => $sprint->id, 'assignee_id' => $me->id]))
            ->assertOk()->viewData('report');

        $this->assertSame(3, $report['kpis']['committed']['value']);
        $this->assertSame(1, $report['kpis']['completed']['value']);
        $this->assertSame(1, $report['kpis']['carried']['value']);
        $this->assertSame([$me->id], $report['delivery']->pluck('user.id')->all());
        $this->assertSame([$moved->id], $report['carry_over']->pluck('id')->all());
    }

    public function test_only_admins_may_filter_the_sprint_report_by_someone_else(): void
    {
        $target = $this->makeUser();
        $url = route('reports.sprints', ['assignee_id' => $target->id]);

        $this->signIn('stakeholder');
        $this->get($url)->assertForbidden();

        foreach ([null, 'projectManager'] as $state) {
            $viewer = $this->signIn($state);
            $this->get($url)->assertForbidden();
            $this->assertSame([$viewer->id], $this->get(route('reports.sprints'))->viewData('users')->pluck('id')->all());
        }

        $this->signIn('admin');
        $this->get($url)->assertOk();
    }
}
