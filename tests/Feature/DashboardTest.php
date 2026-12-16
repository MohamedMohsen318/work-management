<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\OverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * The "my work" block and the ticket status cards on the overview page (/): every number and list is limited to what
 * is assigned to the viewer and to what the viewer may see (Ticket::visibleTo / Task::visibleTo, then the policies).
 *
 * One class, three concerns, each tagged with a group so it can be run alone: dashboard-counters (numbers and lists),
 * dashboard-scopes (who may see what) and dashboard-rendering (the page, the language files, the view).
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Team $a;

    private Team $b;

    private User $member;

    private User $teammate;

    private User $manager;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Team::factory()->create();
        $this->b = Team::factory()->create();
        $this->member = $this->makeUser(null, $this->a);
        $this->teammate = $this->makeUser(null, $this->a);
        $this->manager = $this->makeUser('projectManager', $this->a);
        $this->client = $this->makeUser('stakeholder', $this->a);
    }

    /** Explicit values: the factories pick random priorities and due dates. */
    private function ticket(array $attributes = [], ?User $assignee = null, ?Team $team = null): Ticket
    {
        $factory = Ticket::factory()->priority(Priority::Low);

        if (isset($attributes['status'])) { // a status is a named state, not a column written by hand
            $factory = $factory->status(Arr::pull($attributes, 'status'));
        }

        $ticket = $factory->create($attributes + [
            'team_id' => ($team ?? $this->a)->id,
            'due_date' => now()->addDays(30),
        ]);

        if ($assignee !== null) {
            $ticket->assignees()->attach($assignee->id);
        }

        return $ticket;
    }

    private function task(array $attributes = [], ?User $assignee = null, ?Team $team = null): Task
    {
        $factory = Task::factory();

        if (isset($attributes['status'])) {
            $factory = $factory->status(Arr::pull($attributes, 'status'));
        }

        $task = $factory->create($attributes + [
            'team_id' => ($team ?? $this->a)->id,
            'priority' => Priority::Low,
            'due_date' => now()->addDays(30)->toDateString(),
        ]);

        if ($assignee !== null) {
            $task->assignees()->attach($assignee->id);
        }

        return $task;
    }

    /** @return array<string, mixed> */
    private function personal(User $viewer): array
    {
        return app(OverviewService::class)->personal($viewer);
    }

    /** @return list<string> "ticket:12" style keys of the items the activity rows are about */
    private function subjects(Collection $activity): array
    {
        return $activity->map(fn (ActivityLog $log): string => $log->subject_type.':'.$log->subject_id)->unique()->values()->all();
    }


    #[Group('dashboard-counters')]
    public function test_the_counters_count_only_open_work_assigned_to_the_viewer(): void
    {
        $this->ticket(['due_date' => now()->addDays(2)], $this->member);
        $this->ticket(['due_date' => now()->subDays(2), 'status' => TicketStatus::InProgress], $this->member);
        $this->ticket([], $this->member);
        $this->ticket(['status' => TicketStatus::Draft, 'created_by' => $this->member->id, 'due_date' => now()->addDays(2)], $this->member);
        Ticket::factory()->resolved()->create(['team_id' => $this->a->id, 'due_date' => now()->addDays(2)])->assignees()->attach($this->member->id);
        $this->ticket(['due_date' => now()->addDays(2)]);
        $this->ticket(['due_date' => now()->addDays(2)], $this->teammate);

        $this->task(['due_date' => now()->addDays(3)->toDateString()], $this->member);
        $this->task(['due_date' => now()->subDay()->toDateString(), 'status' => TaskStatus::InProgress], $this->member);
        $this->task([], $this->member, $this->b);
        $this->task(['status' => TaskStatus::Completed, 'due_date' => now()->addDays(2)->toDateString()], $this->member);
        $this->task(['due_date' => now()->addDays(2)->toDateString()]);

        $counters = $this->personal($this->member)['counters'];

        $this->assertSame(3, $counters['open_tickets']);
        $this->assertSame(3, $counters['open_tasks']);
        $this->assertSame(2, $counters['overdue']);
        $this->assertSame(2, $counters['due_soon']);
    }

    #[Group('dashboard-counters')]
    public function test_the_due_soon_window_ends_with_the_seventh_day_from_today(): void
    {
        $this->ticket(['due_date' => now()->addDays(7)], $this->member);
        $this->ticket(['due_date' => now()->addDays(8)], $this->member);
        $this->task(['due_date' => now()->addDays(7)->toDateString()], $this->member);
        $this->task(['due_date' => now()->addDays(8)->toDateString()], $this->member);
        $this->task(['due_date' => now()->toDateString()], $this->member);

        $personal = $this->personal($this->member);

        $this->assertSame(3, $personal['counters']['due_soon']);
        $this->assertSame(0, $personal['counters']['overdue']);
        $this->assertCount(3, $personal['deadlines']);
    }


    #[Group('dashboard-counters')]
    public function test_my_tickets_and_my_tasks_show_five_rows_each_nearest_deadline_first(): void
    {
        foreach ([16, 12, 14, 11, 15, 10, 13] as $days) {
            $this->ticket(['reference' => 'TKT-L'.$days, 'due_date' => now()->addDays($days)], $this->member);
            $this->task(['reference' => 'TSK-L'.$days, 'due_date' => now()->addDays($days)->toDateString()], $this->member);
        }

        $personal = $this->personal($this->member);

        $this->assertSame(['TKT-L10', 'TKT-L11', 'TKT-L12', 'TKT-L13', 'TKT-L14'], $personal['tickets']->pluck('reference')->all());
        $this->assertSame(['TSK-L10', 'TSK-L11', 'TSK-L12', 'TSK-L13', 'TSK-L14'], $personal['tasks']->pluck('reference')->all());
        $this->assertSame(7, $personal['counters']['open_tickets']);
        $this->assertSame(7, $personal['counters']['open_tasks']);
    }

    #[Group('dashboard-counters')]
    public function test_the_lists_never_hold_what_is_assigned_to_somebody_else_or_is_already_closed(): void
    {
        $mine = $this->ticket(['reference' => 'TKT-MINE'], $this->member);
        $this->ticket(['reference' => 'TKT-THEIRS'], $this->teammate);
        $this->ticket(['reference' => 'TKT-NOBODY']);
        $this->task(['reference' => 'TSK-DONE', 'status' => TaskStatus::Cancelled], $this->member);

        $personal = $this->personal($this->member);

        $this->assertSame([$mine->id], $personal['tickets']->pluck('id')->all());
        $this->assertCount(0, $personal['tasks']);
    }

    #[Group('dashboard-counters')]
    public function test_the_deadlines_mix_tickets_and_tasks_nearest_first_and_skip_late_or_far_items(): void
    {
        $this->ticket(['reference' => 'TKT-D5', 'due_date' => now()->addDays(5)], $this->member);
        $this->ticket(['reference' => 'TKT-D1', 'due_date' => now()->addDay()], $this->member);
        $this->ticket(['reference' => 'TKT-D9', 'due_date' => now()->addDays(9)], $this->member);
        $this->ticket(['reference' => 'TKT-LATE', 'due_date' => now()->subDays(2)], $this->member);
        $this->ticket(['reference' => 'TKT-OTHER', 'due_date' => now()->addDays(2)], $this->teammate);
        $this->task(['reference' => 'TSK-D2', 'due_date' => now()->addDays(2)->toDateString()], $this->member);
        $this->task(['reference' => 'TSK-D6', 'due_date' => now()->addDays(6)->toDateString()], $this->member);
        $this->task(['reference' => 'TSK-LATE', 'due_date' => now()->subDay()->toDateString()], $this->member);
        $this->task(['reference' => 'TSK-OTHER', 'due_date' => now()->addDays(2)->toDateString()], $this->teammate);

        $deadlines = $this->personal($this->member)['deadlines'];

        $this->assertSame(['TKT-D1', 'TSK-D2', 'TKT-D5', 'TSK-D6'], $deadlines->pluck('reference')->all());
        $this->assertSame(['ticket', 'task', 'ticket', 'task'], $deadlines->pluck('type')->all());
    }


    #[Group('dashboard-scopes')]
    public function test_recent_activity_covers_only_the_items_the_member_may_see(): void
    {
        $visibleTicket = $this->ticket();
        $visibleTask = $this->task();
        $foreignTicket = $this->ticket([], null, $this->b);
        $foreignTask = $this->task([], null, $this->b);
        $foreignDraft = $this->ticket(['status' => TicketStatus::Draft, 'created_by' => $this->teammate->id]);
        $ownDraft = $this->ticket(['status' => TicketStatus::Draft, 'created_by' => $this->member->id]);

        $subjects = $this->subjects($this->personal($this->member)['activity']);

        $this->assertContains('ticket:'.$visibleTicket->id, $subjects);
        $this->assertContains('task:'.$visibleTask->id, $subjects);
        $this->assertContains('ticket:'.$ownDraft->id, $subjects);
        $this->assertNotContains('ticket:'.$foreignTicket->id, $subjects);
        $this->assertNotContains('task:'.$foreignTask->id, $subjects);
        $this->assertNotContains('ticket:'.$foreignDraft->id, $subjects, 'a draft belongs to its creator');
    }

    #[Group('dashboard-scopes')]
    public function test_a_manager_sees_the_activity_of_every_team_including_drafts(): void
    {
        $foreignTicket = $this->ticket([], null, $this->b);
        $foreignTask = $this->task([], null, $this->b);
        $foreignDraft = $this->ticket(['status' => TicketStatus::Draft, 'created_by' => $this->teammate->id]);

        $subjects = $this->subjects($this->personal($this->manager)['activity']);

        $this->assertContains('ticket:'.$foreignTicket->id, $subjects);
        $this->assertContains('task:'.$foreignTask->id, $subjects);
        $this->assertContains('ticket:'.$foreignDraft->id, $subjects);
    }

    #[Group('dashboard-scopes')]
    public function test_the_activity_list_is_capped_and_newest_first(): void
    {
        foreach (range(1, 12) as $i) {
            $this->task(['reference' => 'TSK-A'.$i]);
        }

        $activity = $this->personal($this->member)['activity'];

        $this->assertCount(OverviewService::ACTIVITY_LIMIT, $activity);
        $this->assertSame($activity->sortByDesc('id')->pluck('id')->all(), $activity->pluck('id')->all());
    }


    #[Group('dashboard-counters')]
    public function test_a_manager_counts_the_work_assigned_to_them_in_any_team(): void
    {
        $this->ticket(['due_date' => now()->addDays(2)], $this->manager, $this->b);
        $this->task(['due_date' => now()->addDays(2)->toDateString()], $this->manager, $this->b);
        $this->ticket([], $this->teammate, $this->b);

        $personal = $this->personal($this->manager);

        $this->assertSame(1, $personal['counters']['open_tickets']);
        $this->assertSame(1, $personal['counters']['open_tasks']);
        $this->assertSame(2, $personal['counters']['due_soon']);
        $this->assertCount(2, $personal['deadlines']);
    }


    #[Group('dashboard-scopes')]
    public function test_a_client_follower_gets_no_internal_counters_or_lists(): void
    {
        $followed = $this->ticket(['due_date' => now()->addDays(2)]);
        $followed->followers()->attach($this->client->id);
        $followed->assignees()->attach($this->client->id);
        $this->task(['due_date' => now()->addDays(2)->toDateString()], $this->client);

        $personal = $this->personal($this->client);

        $this->assertFalse($personal['internal']);
        $this->assertSame(['open_tickets' => 0, 'open_tasks' => 0, 'overdue' => 0, 'due_soon' => 0], $personal['counters']);
        $this->assertCount(0, $personal['tickets']);
        $this->assertCount(0, $personal['tasks']);
        $this->assertCount(0, $personal['deadlines']);
        $this->assertCount(0, $personal['activity']);
    }

    #[Group('dashboard-rendering')]
    public function test_the_page_hides_the_my_work_block_from_a_client_but_keeps_the_status_cards(): void
    {
        $followed = $this->ticket(['status' => TicketStatus::Archived]);
        $followed->followers()->attach($this->client->id);

        $response = $this->actingAs($this->client)->get(route('overview'))->assertOk();

        $response->assertDontSee('data-dash="mine"', false)
            ->assertDontSee('data-dash-list=', false)
            ->assertSee('data-dash-card="archived"', false);
        $this->assertSame(['draft' => 0, 'archived' => 1], $response->viewData('statusCards'));
        $this->assertFalse($response->viewData('mine')['internal']);
    }


    #[Group('dashboard-rendering')]
    public function test_the_status_cards_use_the_existing_service_numbers(): void
    {
        $this->ticket(['status' => TicketStatus::Draft, 'created_by' => $this->member->id]);
        $this->ticket(['status' => TicketStatus::Draft, 'created_by' => $this->teammate->id]);
        $this->ticket(['status' => TicketStatus::Archived]);
        $this->ticket(['status' => TicketStatus::Archived], null, $this->b);

        $response = $this->actingAs($this->member)->get(route('overview'))->assertOk();

        $this->assertSame(['draft' => 1, 'archived' => 1], $response->viewData('statusCards'));
        $response->assertSee('data-dash-count="draft">1<', false)->assertSee('data-dash-count="archived">1<', false);
    }

    #[Group('dashboard-rendering')]
    public function test_the_page_shows_my_work_with_links_to_the_items(): void
    {
        $ticket = $this->ticket(['reference' => 'TKT-PAGE', 'title' => 'Printer on floor two', 'due_date' => now()->addDays(2)], $this->member);
        $task = $this->task(['reference' => 'TSK-PAGE', 'title' => 'Replace the toner', 'due_date' => now()->addDays(3)->toDateString()], $this->member);

        $this->actingAs($this->member)->get(route('overview'))->assertOk()
            ->assertSee('data-dash="mine"', false)
            ->assertSee('data-dash-list="tickets"', false)
            ->assertSee('data-dash-list="tasks"', false)
            ->assertSee('data-dash-list="deadlines"', false)
            ->assertSee('data-dash-list="activity"', false)
            ->assertSee(route('tickets.show', $ticket), false)
            ->assertSee(route('tasks.show', $task), false)
            ->assertSeeText('Printer on floor two')
            ->assertSeeText('Replace the toner')
            ->assertSeeText('My open tickets');
    }

    #[Group('dashboard-rendering')]
    public function test_the_page_keeps_its_existing_blocks(): void
    {
        $this->actingAs($this->manager)->get(route('overview'))->assertOk()
            ->assertSee('data-attn-tab="tickets"', false)
            ->assertSeeText(__('ui.overview.team_workload'))
            ->assertSee('data-dash="mine"', false);
    }

    #[Group('dashboard-rendering')]
    public function test_the_page_renders_in_arabic_right_to_left(): void
    {
        $user = $this->makeUser(null, $this->a, ['locale' => 'ar']);
        $this->ticket([], $user);

        $this->actingAs($user)->get(route('overview'))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSeeText(trans('dashboard.mine.title', [], 'ar'))
            ->assertSeeText(trans('dashboard.mine.open_tickets', [], 'ar'));
    }


    #[Group('dashboard-rendering')]
    public function test_the_two_dashboard_language_files_have_the_same_keys_and_placeholders(): void
    {
        $en = Arr::dot(require lang_path('en/dashboard.php'));
        $ar = Arr::dot(require lang_path('ar/dashboard.php'));

        $this->assertSame(array_keys($en), array_keys($ar));

        foreach ($en as $key => $text) {
            preg_match_all('/:[a-z_]+/', $text, $enHolders);
            preg_match_all('/:[a-z_]+/', $ar[$key], $arHolders);
            $this->assertEqualsCanonicalizing($enHolders[0], $arHolders[0], "dashboard.$key: placeholders differ");
        }
    }

    #[Group('dashboard-rendering')]
    public function test_the_dashboard_view_has_no_comments_and_no_unescaped_output(): void
    {
        $view = File::get(resource_path('views/overview/_mine.blade.php'));

        $this->assertStringNotContainsString('{{--', $view);
        $this->assertStringNotContainsString('<!--', $view);
        $this->assertStringNotContainsString('{!!', $view);
    }
}
