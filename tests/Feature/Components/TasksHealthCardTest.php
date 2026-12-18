<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Models\Sprint;
use App\Models\Task;
use App\Services\Operations\Work\TaskInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\LoadsTaskAreaRoutes;

/** <x-tasks.health-card>: deadline health of the tasks. A wrapper around the shared health card. */
class TasksHealthCardTest extends ComponentTestCase
{
    use LoadsTaskAreaRoutes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadTaskAreaRoutes();
    }

    public function test_an_empty_system_is_healthy(): void
    {
        $this->signIn('admin');

        $html = $this->render('<x-tasks.health-card />');

        $this->assertStringContainsString('data-health-level="healthy"', $html);
        $this->assertStringContainsString('Task health', $html);
        $this->assertStringContainsString('Healthy', $html);
    }

    public function test_an_overdue_task_makes_it_at_risk(): void
    {
        $this->signIn('admin');
        Task::factory()->create(['due_date' => now()->subDays(2)->toDateString()]);

        $html = $this->render('<x-tasks.health-card />');

        $this->assertStringContainsString('data-health-level="at_risk"', $html);
        $this->assertStringContainsString('At risk', $html);
        $this->assertStringContainsString('style="width: 100%"', $html);
    }

    public function test_it_prints_its_thresholds(): void
    {
        $this->signIn('admin');

        $html = $this->render('<x-tasks.health-card />');

        $this->assertStringContainsString(TaskInsightService::AT_RISK_OVERDUE_PERCENT.'%', $html);
        $this->assertStringContainsString('within '.TaskInsightService::SOON_DAYS.' days', $html);
    }

    public function test_long_stalled_blocked_tasks_are_mentioned(): void
    {
        $this->signIn('admin');
        $sprint = Sprint::factory()->active()->create();
        $task = Task::factory()->blocked()->create(['team_id' => $sprint->team_id, 'sprint_id' => $sprint->id]);
        $task->update(['blocked_at' => now()->subDays(10)]);

        $this->assertStringContainsString('stalled in a sprint for 7 days or more', $this->render('<x-tasks.health-card />'));
    }

    #[Group('after-change')]
    public function test_the_wrapper_prints_exactly_what_the_shared_health_card_prints(): void
    {
        $this->signIn('admin');
        Task::factory()->create(['due_date' => now()->subDays(2)->toDateString()]);
        Task::factory()->create(['due_date' => now()->addDays(30)->toDateString()]);

        $wrapper = $this->render('<x-tasks.health-card />');
        $shared = $this->render('<x-health-card :health="$h" lang="task_planning.health" :soon-days="$soon" :risk-percent="$risk" :stalled-days="$stalled" />', [
            'h' => app(TaskInsightService::class)->forViewer(auth()->user())->health(),
            'soon' => TaskInsightService::SOON_DAYS,
            'risk' => TaskInsightService::AT_RISK_OVERDUE_PERCENT,
            'stalled' => TaskInsightService::LONG_STALLED_DAYS,
        ]);

        $this->assertSame($this->normalised($shared), $this->normalised($wrapper));
    }
}
