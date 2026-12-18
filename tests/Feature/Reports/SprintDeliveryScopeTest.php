<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A member sees their own delivery in the sprint report, never a colleague's; managers keep the whole table. */
class SprintDeliveryScopeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Team, 1: Sprint, 2: User, 3: Task} team, sprint, the colleague (one task) and an unassigned completed task */
    private function sprintWithTwoAssignees(): array
    {
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $colleague = $this->makeUser(null, $team);
        $in = ['team_id' => $team->id, 'sprint_id' => $sprint->id];

        $mine = Task::factory()->status(TaskStatus::Completed)->create($in);
        $theirs = Task::factory()->create($in);
        $colleague->assignedTasks()->attach($theirs->id);

        return [$team, $sprint, $colleague, $mine];
    }

    public function test_a_manager_still_sees_every_assignee(): void
    {
        [$team, $sprint, $colleague, $mine] = $this->sprintWithTwoAssignees();
        $other = $this->makeUser(null, $team);
        $other->assignedTasks()->attach($mine->id);
        // A manager is held to their own team, like every other report reader (only the owner reads every team), so
        // the manager who keeps the whole delivery table is one of this sprint's team.
        $this->signIn('projectManager', $team);

        $report = $this->get(route('reports.sprints', ['sprint_id' => $sprint->id]))->assertOk()->viewData('report');

        $this->assertEqualsCanonicalizing([$colleague->id, $other->id], $report['delivery']->pluck('user.id')->all());
    }
}
