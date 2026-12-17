<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\OverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The rules behind the tabs of the "Needs attention" card (OverviewService::summary()['attention']). */
class OverviewAttentionRulesTest extends TestCase
{
    use RefreshDatabase;

    private function attention(): array
    {
        return app(OverviewService::class)->summary($this->makeUser('projectManager'))['attention'];
    }

    private function ticket(array $attributes = []): Ticket
    {
        // the test's own team: a manager's card only counts what their team holds (paper 3.2.1)
        return Ticket::factory()->create($attributes + [
            'team_id' => $this->defaultTeam()->id, 'priority' => Priority::Low, 'due_date' => now()->addDays(30),
        ]);
    }

    private function task(array $attributes = []): Task
    {
        return Task::factory()->create($attributes + [
            'team_id' => $this->defaultTeam()->id, 'priority' => Priority::Low, 'due_date' => now()->addDays(30)->toDateString(),
        ]);
    }

    public function test_tickets_tab_takes_open_tickets_that_are_overdue_due_soon_or_critical(): void
    {
        $overdue = $this->ticket(['due_date' => now()->subDay()]);
        $soon = $this->ticket(['due_date' => now()->addDay()]);
        $critical = $this->ticket(['priority' => Priority::Critical]);
        $this->ticket(['due_date' => now()->startOfDay()->addDays(4)]);
        $this->ticket(['priority' => Priority::Critical, 'status' => 'resolved', 'resolved_at' => now()]);

        $ids = $this->attention()['tickets']['items']->pluck('model.id')->all();

        $this->assertEqualsCanonicalizing([$overdue->id, $soon->id, $critical->id], $ids);
        $this->assertSame(3, $this->attention()['tickets']['total']);
    }

    public function test_tasks_tab_takes_unfinished_unblocked_tasks_due_within_three_days(): void
    {
        $overdue = $this->task(['due_date' => now()->subDay()->toDateString()]);
        $edge = $this->task(['due_date' => now()->addDays(3)->toDateString()]);
        $this->task(['due_date' => now()->addDays(4)->toDateString()]);
        $this->task(['status' => TaskStatus::Completed, 'due_date' => now()->subDay()->toDateString()]);
        $this->task(['status' => TaskStatus::Cancelled, 'due_date' => now()->subDay()->toDateString()]);
        $this->task(['status' => TaskStatus::Blocked, 'blocked_reason' => 'x', 'due_date' => now()->subDay()->toDateString()]);

        $ids = $this->attention()['tasks']['items']->pluck('model.id')->all();

        $this->assertEqualsCanonicalizing([$overdue->id, $edge->id], $ids);
    }

    public function test_blocked_tab_takes_every_unfinished_blocked_task_whatever_its_due_date(): void
    {
        $far = $this->task(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Vendor']);
        $late = $this->task(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Legal', 'due_date' => now()->subDays(4)->toDateString()]);

        $blocked = $this->attention()['blocked'];

        $this->assertSame(2, $blocked['total']);
        $this->assertEqualsCanonicalizing([$far->id, $late->id], $blocked['items']->pluck('model.id')->all());
        $this->assertSame(0, $this->attention()['tasks']['total'], 'a blocked task is never counted twice');
        $this->assertEqualsCanonicalizing(['Vendor', 'Legal'], $blocked['items']->pluck('blocked_reason')->all());
    }

    public function test_each_tab_is_sorted_by_due_date_with_undated_items_last_and_capped(): void
    {
        $late = $this->ticket(['priority' => Priority::Critical, 'due_date' => now()->addDays(10)]);
        $undated = $this->ticket(['priority' => Priority::Critical, 'due_date' => null]);
        $first = $this->ticket(['priority' => Priority::Critical, 'due_date' => now()->addDay()]);

        $this->assertSame([$first->id, $late->id, $undated->id], $this->attention()['tickets']['items']->pluck('model.id')->all());

        foreach (range(1, OverviewService::ATTENTION_LIMIT + 2) as $i) {
            $this->task(['status' => TaskStatus::Blocked, 'blocked_reason' => "r$i"]);
        }

        $blocked = $this->attention()['blocked'];
        $this->assertCount(OverviewService::ATTENTION_LIMIT, $blocked['items']);
        $this->assertSame(OverviewService::ATTENTION_LIMIT + 2, $blocked['total']);
    }

    public function test_the_default_tab_is_the_first_one_that_has_something(): void
    {
        $empty = ['tickets' => ['total' => 0], 'tasks' => ['total' => 0], 'blocked' => ['total' => 0]];

        $this->assertSame('tickets', OverviewService::defaultAttentionTab($empty));
        $this->assertSame('tasks', OverviewService::defaultAttentionTab(['tasks' => ['total' => 2]] + $empty));
        $this->assertSame('blocked', OverviewService::defaultAttentionTab(['blocked' => ['total' => 1]] + $empty));
        $this->assertSame('tickets', OverviewService::defaultAttentionTab(['tickets' => ['total' => 1], 'blocked' => ['total' => 5]] + $empty));
        $this->assertSame('tickets', OverviewService::defaultAttentionTab([]));
    }

    public function test_summary_exposes_the_default_tab(): void
    {
        $this->task(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Vendor']);

        $this->assertSame('blocked', app(OverviewService::class)->summary($this->makeUser('projectManager'))['attention_tab']);
    }
}
