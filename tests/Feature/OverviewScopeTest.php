<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\OverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/** OverviewService applies Task::visibleTo and Sprint::visibleTo for the viewer (tickets are not scoped yet: Ticket::visibleTo is Amal's). */
class OverviewScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $a;

    private Team $b;

    private User $member;

    private Team $c;

    private User $owner;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Team::factory()->create();
        $this->b = Team::factory()->create();
        $this->c = Team::factory()->create();
        $this->member = $this->makeUser(null, $this->a);
        // Phase 2: the one person who counts every team is the owner. A manager counts their own team like everybody
        // else, and somebody from a team with no work in this scenario counts nothing.
        $this->owner = $this->makeUser('admin', $this->a);
        $this->stranger = $this->makeUser(null, $this->c);
    }

    /** @param array<string, mixed> $attributes */
    private function task(Team $team, array $attributes = []): Task
    {
        return Task::factory()->create($attributes + ['team_id' => $team->id, 'due_date' => now()->addDays(30)->toDateString()]);
    }

    /** @return array<string, mixed> */
    private function summary(User $viewer): array
    {
        return app(OverviewService::class)->summary($viewer);
    }

    private function privately(string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod(OverviewService::class, $method))->invoke(app(OverviewService::class), ...$arguments);
    }

    public function test_the_stat_cards_count_only_the_tasks_the_viewer_may_see(): void
    {
        $this->task($this->a);
        $this->task($this->a, ['due_date' => now()->subDay()->toDateString()]);
        $this->task($this->b);
        $this->task($this->b);
        $this->task($this->b, ['due_date' => now()->subDay()->toDateString()]);

        $this->assertSame(2, $this->summary($this->member)['stats']['open_tasks']['value']);
        $this->assertSame(5, $this->summary($this->owner)['stats']['open_tasks']['value']);
        $this->assertSame(0, $this->summary($this->stranger)['stats']['open_tasks']['value']);

        $this->assertSame(1, $this->summary($this->member)['stats']['overdue']['value']);
        $this->assertSame(2, $this->summary($this->owner)['stats']['overdue']['value']);
        $this->assertSame(0, $this->summary($this->stranger)['stats']['overdue']['value']);
    }

    public function test_a_member_also_counts_tasks_they_created_or_are_assigned_to_in_other_teams(): void
    {
        $this->task($this->b, ['created_by' => $this->member->id]);
        $this->task($this->b)->assignees()->attach($this->member->id);
        $this->task($this->b);

        $this->assertSame(2, $this->summary($this->member)['stats']['open_tasks']['value']);
    }

    public function test_the_week_ago_comparison_uses_the_same_scope(): void
    {
        $old = ['created_at' => now()->subDays(10), 'due_date' => now()->subDays(8)->toDateString()];
        $this->task($this->a, $old);
        $this->task($this->b, $old);
        $weekAgo = now()->subDays(7);

        $this->assertSame(1, $this->privately('openTasksAt', $weekAgo, $this->member));
        $this->assertSame(2, $this->privately('openTasksAt', $weekAgo, $this->owner));
        $this->assertSame(0, $this->privately('openTasksAt', $weekAgo, $this->stranger));

        $this->assertSame(1, $this->privately('overdueAt', $weekAgo, $this->member));
        $this->assertSame(2, $this->privately('overdueAt', $weekAgo, $this->owner));
        $this->assertSame(0, $this->privately('overdueAt', $weekAgo, $this->stranger));
    }

    public function test_the_attention_tabs_list_only_visible_tasks(): void
    {
        $this->task($this->a, ['title' => 'Blocked in A', 'status' => TaskStatus::Blocked, 'blocked_reason' => 'Vendor']);
        $this->task($this->b, ['title' => 'Blocked in B', 'status' => TaskStatus::Blocked, 'blocked_reason' => 'Vendor']);
        $this->task($this->a, ['title' => 'Late in A', 'due_date' => now()->subDay()->toDateString()]);
        $this->task($this->b, ['title' => 'Late in B', 'due_date' => now()->subDay()->toDateString()]);

        $member = $this->summary($this->member)['attention'];
        $this->assertSame(1, $member['blocked']['total']);
        $this->assertSame(['Blocked in A'], $member['blocked']['items']->pluck('title')->all());
        $this->assertSame(1, $member['tasks']['total']);
        $this->assertSame(['Late in A'], $member['tasks']['items']->pluck('title')->all());

        $manager = $this->summary($this->owner)['attention'];
        $this->assertSame(2, $manager['blocked']['total']);
        $this->assertSame(2, $manager['tasks']['total']);

        $client = $this->summary($this->stranger)['attention'];
        $this->assertSame(0, $client['blocked']['total']);
        $this->assertSame(0, $client['tasks']['total']);
    }

    public function test_the_current_sprint_is_one_the_viewer_may_see_and_lists_only_visible_tasks(): void
    {
        $sprintA = Sprint::factory()->active()->create(['team_id' => $this->a->id]);
        Sprint::factory()->active()->create(['team_id' => $this->b->id]);
        $this->task($this->a, ['sprint_id' => $sprintA->id, 'title' => 'Own team task']);
        $this->task($this->b, ['sprint_id' => $sprintA->id, 'title' => 'Foreign task']);

        $member = $this->summary($this->member)['sprint'];
        $this->assertSame($sprintA->id, $member['model']->id);
        $this->assertSame(['Own team task'], $member['overview']['tasks']->pluck('title')->all());

        $manager = $this->summary($this->owner)['sprint'];
        $this->assertSame($sprintA->id, $manager['model']->id);
        $this->assertCount(2, $manager['overview']['tasks']);

        $this->assertNull($this->summary($this->makeUser(null, Team::factory()->create()))['sprint'], 'a team without an active sprint must not be shown another team\'s sprint');
        $this->assertNull($this->summary($this->stranger)['sprint']);
    }

    public function test_the_workload_card_counts_only_the_tasks_the_viewer_may_see(): void
    {
        $colleague = $this->makeUser(null, $this->a);
        $this->task($this->a)->assignees()->attach($colleague->id);
        $this->task($this->b)->assignees()->attach($colleague->id);

        $seenByMember = $this->summary($this->member)['workload']->firstWhere('id', $colleague->id);
        $seenByManager = $this->summary($this->owner)['workload']->firstWhere('id', $colleague->id);

        // Phase 7: a member's workload card is their own work only; the owner still sees everybody.
        $this->assertNull($seenByMember);
        $this->assertSame(2, $seenByManager->tasks_count);
    }
}
