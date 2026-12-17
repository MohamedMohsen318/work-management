<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoadsTaskAreaRoutes;
use Tests\TestCase;

class TaskWidgetsTest extends TestCase
{
    use LoadsTaskAreaRoutes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadTaskAreaRoutes();
    }

    public function test_the_workload_page_shows_people_cards_and_the_legend(): void
    {
        $me = $this->signIn();
        $dana = $this->makeUser(team: $me->team, attributes: ['name' => 'Dana Workload']);
        foreach (range(1, 4) as $i) {
            Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $me->team_id])->assignees()->attach($dana);
        }

        $this->get(route('tasks.workload'))->assertOk()
            ->assertSeeText('Task workload')
            ->assertSeeText('Dana Workload')
            ->assertSeeText('Overloaded')
            ->assertSeeText('Task health')
            ->assertSeeText('Backlog');
    }

    public function test_the_workload_page_renders_in_arabic(): void
    {
        $this->signIn()->update(['locale' => 'ar']);

        $this->get(route('tasks.workload'))->assertOk()->assertSeeText('توزيع المهام')->assertSeeText('صحة المهام');
    }

    public function test_guests_cannot_open_the_workload_page_and_staff_can(): void
    {
        $this->get(route('tasks.workload'))->assertRedirect(route('login'));

        // The read-only client role is gone: an operations member is staff and opens the workload page, inside the
        // scope rule (DashboardRoleScopeTest and TaskVisibilityTest assert what they see there).
        $this->signIn('outsider');
        $this->get(route('tasks.workload'))->assertOk();
    }

    public function test_the_backlog_card_component_renders_on_its_own(): void
    {
        $this->signIn('admin');
        Task::factory()->status(TaskStatus::Draft)->create();

        $this->blade('<x-tasks.backlog-card />')
            ->assertSee(route('backlog.index'), false)
            ->assertSeeText('Backlog');
    }

    public function test_the_health_card_component_reports_the_level(): void
    {
        $this->signIn('admin');
        $this->blade('<x-tasks.health-card />')->assertSee('data-health-level="healthy"', false);

        Task::factory()->create(['due_date' => now()->subDays(2)->toDateString()]);

        $this->blade('<x-tasks.health-card />')->assertSee('data-health-level="at_risk"', false)->assertSeeText('Overdue');
    }

    public function test_the_health_card_mentions_long_stalled_tasks(): void
    {
        $this->signIn('admin');
        $sprint = Sprint::factory()->active()->create();
        $task = Task::factory()->blocked()->create(['team_id' => $sprint->team_id, 'sprint_id' => $sprint->id]);
        $task->update(['blocked_at' => now()->subDays(10)]);

        $this->blade('<x-tasks.health-card />')->assertSeeText('stalled in a sprint for 7 days or more');
    }
}
