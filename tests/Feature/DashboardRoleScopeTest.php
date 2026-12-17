<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\OverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The dashboard per role, the draft rules of its numbers and the people the workload card may name.
 * Draft tasks are not work yet (the same rule as TaskInsightService and the employee work report); draft and
 * archived tickets are left out of the comparison with a week ago exactly as they are left out of the current number.
 */
class DashboardRoleScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $a;

    private Team $b;

    private User $admin;

    private User $manager;

    private User $member;

    private User $teammate;

    private User $outsider;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Team::factory()->create();
        $this->b = Team::factory()->create();
        $this->admin = $this->makeUser('admin', $this->a);
        $this->manager = $this->makeUser('projectManager', $this->a);
        $this->member = $this->makeUser(null, $this->a, ['name' => 'Member Alpha']);
        $this->teammate = $this->makeUser(null, $this->a, ['name' => 'Teammate Bravo']);
        $this->outsider = $this->makeUser(null, $this->b, ['name' => 'Outsider Zanzibar']);
        $this->client = $this->makeUser('outsider', $this->a, ['name' => 'Client Charlie']);
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(array $attributes = [], ?Team $team = null): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'team_id' => ($team ?? $this->a)->id,
            'created_by' => $this->manager->id,
            'priority' => Priority::Low,
            'due_date' => now()->addDays(30),
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function task(array $attributes = [], ?Team $team = null, ?User $assignee = null): Task
    {
        $task = Task::factory()->create($attributes + [
            'team_id' => ($team ?? $this->a)->id,
            'created_by' => $this->manager->id,
            'priority' => Priority::Low,
            'due_date' => now()->addDays(30)->toDateString(),
        ]);

        if ($assignee !== null) {
            $task->assignees()->attach($assignee->id);
        }

        return $task;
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

    /** @return list<string> */
    private function references(iterable $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[] = is_array($row) ? $row['reference'] : $row->reference;
        }

        return $out;
    }

    // ------------------------------------------------------------ draft tasks

    public function test_a_draft_task_is_not_counted_as_open_or_overdue_work_anywhere_on_the_dashboard(): void
    {
        $real = $this->task(['due_date' => now()->subDay()->toDateString()], null, $this->member);
        $lateDraft = $this->task(['status' => TaskStatus::Draft, 'due_date' => now()->subDays(2)->toDateString()], null, $this->member);
        $soonDraft = $this->task(['status' => TaskStatus::Draft, 'due_date' => now()->addDays(2)->toDateString()], null, $this->member);

        foreach ([$this->member, $this->manager, $this->admin] as $viewer) {
            $summary = $this->summary($viewer);

            $this->assertSame(1, $summary['stats']['open_tasks']['value'], 'open tasks for '.$viewer->role->value);
            $this->assertSame(1, $summary['stats']['overdue']['value'], 'overdue for '.$viewer->role->value);
            $this->assertSame(1, $summary['attention']['tasks']['total']);
            $this->assertSame([$real->reference], $this->references($summary['attention']['tasks']['items']));
        }

        $row = $this->summary($this->manager)['workload']->firstWhere('id', $this->member->id);
        $this->assertSame(1, $row->tasks_count);

        $mine = app(OverviewService::class)->personal($this->member);
        $this->assertSame(1, $mine['counters']['open_tasks']);
        $this->assertSame(1, $mine['counters']['overdue']);
        $this->assertSame(0, $mine['counters']['due_soon']);
        $this->assertSame([$real->reference], $this->references($mine['tasks']));
        $this->assertSame([], $this->references($mine['deadlines']));
        $this->assertNotContains($lateDraft->reference, $this->references($mine['tasks']));
        $this->assertNotContains($soonDraft->reference, $this->references($mine['deadlines']));
    }

    public function test_a_blocked_task_still_appears_and_a_draft_never_does_in_the_blocked_tab(): void
    {
        $blocked = $this->task(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting for access']);
        $this->task(['status' => TaskStatus::Draft]);

        $tab = $this->summary($this->manager)['attention']['blocked'];

        $this->assertSame(1, $tab['total']);
        $this->assertSame([$blocked->reference], $this->references($tab['items']));
    }

    public function test_the_comparison_with_a_week_ago_ignores_draft_tasks(): void
    {
        $moment = now()->subDays(7);
        $old = ['created_at' => now()->subDays(10), 'due_date' => now()->subDays(8)->toDateString()];
        $this->task($old);
        $this->task($old + ['status' => TaskStatus::Draft]);

        $this->assertSame(1, $this->privately('openTasksAt', $moment, $this->manager));
        $this->assertSame(1, $this->privately('overdueAt', $moment, $this->manager));
    }

    // ---------------------------------------------- draft and archived tickets

    public function test_the_ticket_baselines_use_the_same_conditions_as_the_current_numbers(): void
    {
        $moment = now()->subDays(7);
        $old = ['created_at' => now()->subDays(10), 'due_date' => now()->subDays(8)];

        $this->ticket($old);
        $this->ticket($old + ['status' => TicketStatus::Draft]);
        $this->ticket($old + ['status' => TicketStatus::Archived, 'resolved_at' => now()->subDay()]);

        $this->assertSame(1, $this->privately('openTicketsAt', $moment, $this->manager));
        $this->assertSame(1, $this->privately('overdueAt', $moment, $this->manager));
        $this->assertSame(1, $this->summary($this->manager)['stats']['open_tickets']['value']);
    }

    public function test_a_draft_ticket_of_somebody_else_changes_no_number_and_no_list(): void
    {
        $this->ticket(['status' => TicketStatus::Draft, 'priority' => Priority::Critical, 'due_date' => now()->subDay()]);

        foreach ([$this->member, $this->manager, $this->admin] as $viewer) {
            $summary = $this->summary($viewer);

            $this->assertSame(0, $summary['stats']['open_tickets']['value']);
            $this->assertSame(0, $summary['stats']['overdue']['value']);
            $this->assertSame(0, $summary['attention']['tickets']['total']);
        }
    }

    // --------------------------------------------------------- workload names

    public function test_a_member_sees_only_their_own_work_in_the_workload_card(): void
    {
        $this->task([], $this->b, $this->outsider);

        // Phase 7: one dashboard per role. The owner sees every team, a manager their team, a member only themselves.
        $ids = $this->summary($this->member)['workload']->pluck('id')->all();

        $this->assertSame([$this->member->id], $ids);
        $this->assertNotContains($this->teammate->id, $ids);
        $this->assertNotContains($this->outsider->id, $ids);
    }

    public function test_managers_and_admins_see_every_active_member_in_the_workload_card(): void
    {
        $this->task([], null, $this->member);
        $this->task([], null, $this->member);
        $this->task([], $this->b, $this->outsider);

        // Phase 2: the owner is the one viewer whose workload card holds every team's people.
        $ownerIds = $this->summary($this->admin)['workload']->pluck('id')->all();
        $this->assertContains($this->outsider->id, $ownerIds);
        $this->assertContains($this->member->id, $ownerIds);

        $managerIds = $this->summary($this->manager)['workload']->pluck('id')->all();
        $this->assertNotContains($this->outsider->id, $managerIds);
        $this->assertContains($this->member->id, $managerIds);
    }

    public function test_the_page_never_prints_the_name_of_somebody_outside_the_members_scope(): void
    {
        $this->task([], $this->b, $this->outsider);

        $this->actingAs($this->member)->get(route('overview'))->assertOk()
            ->assertDontSee('Outsider Zanzibar')
            ->assertDontSee('Teammate Bravo');

        $this->actingAs($this->manager)->get(route('overview'))->assertOk()->assertDontSee('Outsider Zanzibar');
        $this->actingAs($this->admin)->get(route('overview'))->assertOk()->assertSee('Outsider Zanzibar');
    }

    public function test_the_role_filter_cannot_widen_the_names_a_member_may_see(): void
    {
        $this->task([], $this->b, $this->outsider);

        $this->actingAs($this->member)->get(route('overview', ['role' => 'team_member']))->assertOk()
            ->assertDontSee('Outsider Zanzibar');
    }

    // ------------------------------------------------------------ per role page

    public function test_the_page_differs_by_role_and_a_client_never_gets_the_internal_cards(): void
    {
        $hidden = $this->ticket(['title' => 'Hidden zebra ticket']);

        foreach ([$this->admin, $this->manager, $this->member] as $viewer) {
            $this->actingAs($viewer)->get(route('overview'))->assertOk()
                ->assertSee(__('ui.overview.team_workload'))
                ->assertSee(__('ui.overview.needs_attention'))
                ->assertSee('data-dash="mine"', false);
        }

        // Phase 2 removed the read-only client role, so there is no role that gets a reduced dashboard: an operations
        // member sees the same cards as anybody else, filled with their own team's numbers.
        // The cards are scope-based, so the ticket counts for them; the my-work list holds what concerns the viewer
        // (assigned, followed or in their team's attention list), which is why the ticket itself is not printed there.
        $this->actingAs($this->client)->get(route('overview'))->assertOk()
            ->assertSee(__('ui.overview.team_workload'))
            ->assertSee(__('ui.overview.needs_attention'))
            ->assertSee('data-dash="mine"', false);

        $this->assertSame(1, $this->summary($this->client)['stats']['open_tickets']['value']);
        $this->assertSame(0, $this->summary($this->client)['stats']['open_tasks']['value']);
    }

    public function test_a_member_does_not_get_the_tickets_and_tasks_of_another_team(): void
    {
        $mine = $this->ticket(['title' => 'Own team ticket', 'priority' => Priority::Critical]);
        $other = $this->ticket(['title' => 'Other team ticket', 'priority' => Priority::Critical], $this->b);

        $page = $this->actingAs($this->member)->get(route('overview'))->assertOk();

        $page->assertSee($mine->title)->assertDontSee($other->title);
        $this->assertSame(1, $this->summary($this->member)['attention']['tickets']['total']);
        $this->assertSame(2, $this->summary($this->manager)['attention']['tickets']['total']);
    }

    public function test_an_empty_dashboard_and_an_unknown_role_filter_still_render(): void
    {
        foreach ([$this->admin, $this->manager, $this->member, $this->client] as $viewer) {
            $this->actingAs($viewer)->get(route('overview'))->assertOk();
        }

        $this->actingAs($this->manager)->get(route('overview', ['role' => 'not-a-role']))->assertOk();
        $this->assertSame(0, $this->summary($this->manager)['stats']['open_tasks']['value']);
        $this->assertNull($this->summary($this->client)['sprint']);
    }
}
