<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\TicketInsightService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Tickets backlog item 3: open-tickets card, health card and the workload table. */
class TicketInsightWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // routes/tickets.php is registered in bootstrap/app.php by the project owner; the tests do not wait for that.
        if (! Route::has('tickets.workload')) {
            Route::middleware('web')->group(base_path('routes/tickets.php'));
            app('router')->getRoutes()->refreshNameLookups();
        }

        $this->travelTo(Carbon::parse('2026-12-11 15:30:00'));
    }

    private function service(): TicketInsightService
    {
        return app(TicketInsightService::class);
    }

    private function ticket(?string $due, array $attributes = []): Ticket
    {
        return Ticket::factory()->create(['due_date' => $due] + $attributes);
    }

    private function assigned(User $user, Ticket $ticket): Ticket
    {
        $ticket->assignees()->attach($user->id);

        return $ticket;
    }

    // ------------------------------------------------------------------ health

    public function test_health_counts_open_tickets_in_four_states_and_ignores_the_rest(): void
    {
        $this->ticket('2026-12-10');                                   // overdue (date-only, yesterday)
        $this->ticket('2026-12-11 09:00:00');                          // overdue (earlier today, with a time)
        $this->ticket('2026-12-11');                                   // soon (date-only today lasts all day)
        $this->ticket('2026-12-14 12:00:00', ['status' => TicketStatus::InProgress->value]); // soon
        $this->ticket('2026-12-15');                                   // on time
        $this->ticket(null);                                           // no deadline
        $this->ticket('2026-12-01', ['status' => TicketStatus::Resolved->value]);
        $this->ticket('2026-12-01', ['status' => TicketStatus::Archived->value]);
        $this->ticket('2026-12-01', ['status' => TicketStatus::Draft->value]);

        $health = $this->service()->health();

        $this->assertSame(
            ['on_time' => 1, 'soon' => 2, 'overdue' => 2, 'no_deadline' => 1, 'total' => 6],
            array_intersect_key($health, array_flip(['on_time', 'soon', 'overdue', 'no_deadline', 'total'])),
        );
        $this->assertSame(40, $health['overdue_percent'], 'overdue / tickets that have a deadline (2 of 5)');
    }

    public function test_the_sql_agrees_with_the_php_rule_on_every_boundary(): void
    {
        $due = [
            '2026-12-11 15:29:59', '2026-12-11 15:30:00', '2026-12-11', '2026-12-10', '2026-12-10 23:59:59',
            '2026-12-14', '2026-12-14 23:59:59', '2026-12-15', '2026-12-15 00:00:01', null,
        ];
        $expected = ['on_time' => 0, 'soon' => 0, 'overdue' => 0, 'no_deadline' => 0];

        foreach ($due as $moment) {
            $this->ticket($moment);
            $expected[TicketInsightService::classify($moment === null ? null : Carbon::parse($moment))]++;
        }

        $health = $this->service()->health();

        foreach ($expected as $state => $count) {
            $this->assertSame($count, $health[$state], $state);
        }
    }

    public function test_the_level_turns_at_risk_at_exactly_twenty_percent_of_the_dated_tickets(): void
    {
        foreach (range(1, 4) as $i) {
            $this->ticket('2026-12-20');
        }
        $this->ticket('2026-12-01');
        $this->assertSame('at_risk', $this->service()->health()['level'], '1 of 5 = 20%');

        Ticket::query()->delete();
        foreach (range(1, 5) as $i) {
            $this->ticket('2026-12-20');
        }
        $this->ticket('2026-12-01');
        $this->assertSame('healthy', $this->service()->health()['level'], '1 of 6 = 17%');
    }

    public function test_tickets_without_a_deadline_never_make_it_at_risk(): void
    {
        $this->ticket(null);
        $this->ticket(null);

        $health = $this->service()->health();

        $this->assertSame('healthy', $health['level']);
        $this->assertSame(0, $health['overdue_percent']);
        $this->assertSame(2, $health['no_deadline']);
    }

    public function test_a_long_wait_is_counted_from_the_day_the_ticket_entered_its_current_status(): void
    {
        $old = Ticket::factory()->status(TicketStatus::OnHold)->create();
        $edge = Ticket::factory()->status(TicketStatus::WaitingForCustomerResponse)->create();
        $recent = Ticket::factory()->status(TicketStatus::WaitingForOperations)->create();
        $moved = Ticket::factory()->status(TicketStatus::InProgress)->create();
        $resolved = Ticket::factory()->status(TicketStatus::Resolved)->create();

        foreach ([[$old, 'on_hold', 8], [$edge, 'waiting_for_customer_response', 7], [$recent, 'waiting_for_operations', 6], [$moved, 'on_hold', 20], [$resolved, 'on_hold', 30]] as [$ticket, $status, $days]) {
            TicketActivity::query()->create(['ticket_id' => $ticket->id, 'action' => 'status_changed', 'to_status' => $status, 'created_at' => now()->subDays($days)]);
        }

        $this->assertSame(2, $this->service()->health()['long_stalled'], 'on hold 8 days + waiting exactly 7 days');
    }

    // ---------------------------------------------------------------- workload

    public function test_the_workload_has_a_row_per_active_assignee_most_overdue_first(): void
    {
        $anna = $this->makeUser(null, null, ['name' => 'Anna Alpha']);
        $bob = $this->makeUser(null, null, ['name' => 'Bob Beta']);
        $gone = $this->makeUser('inactive', null, ['name' => 'Gone Gamma']);

        $this->assigned($bob, $this->ticket('2026-12-01'));
        $this->assigned($bob, $this->ticket('2026-12-02', ['status' => TicketStatus::InProgress->value]));
        $shared = $this->assigned($anna, $this->ticket('2026-12-12'));
        $shared->assignees()->attach($bob->id);
        $this->assigned($anna, $this->ticket('2026-12-30', ['status' => TicketStatus::OnHold->value]));
        $this->assigned($anna, $this->ticket('2026-12-01', ['status' => TicketStatus::Resolved->value]));
        $this->assigned($anna, $this->ticket('2026-12-01', ['status' => TicketStatus::Draft->value]));
        $this->assigned($gone, $this->ticket('2026-12-01'));
        $this->ticket('2026-12-01');

        $workload = $this->service()->workload();

        $this->assertSame(['Bob Beta', 'Anna Alpha'], $workload['rows']->pluck('name')->all());
        $this->assertSame(['open' => 3, 'in_progress' => 1, 'waiting' => 0, 'soon' => 1, 'overdue' => 2], collect($workload['rows'][0])->only(['open', 'in_progress', 'waiting', 'soon', 'overdue'])->all());
        $this->assertSame(['open' => 2, 'in_progress' => 0, 'waiting' => 1, 'soon' => 1, 'overdue' => 0], collect($workload['rows'][1])->only(['open', 'in_progress', 'waiting', 'soon', 'overdue'])->all());
        $this->assertSame(1, $workload['unassigned'], 'the inactive person still has the ticket, only the loose one is unassigned');
    }

    // ----------------------------------------------------------- page + cards

    public function test_the_page_needs_a_login_and_every_signed_in_role_can_read_it(): void
    {
        $this->get('/ticket-workload')->assertRedirect(route('login'));

        foreach (['outsider', 'admin'] as $role) {
            $this->actingAs($this->makeUser($role))->get(route('tickets.workload'))->assertOk();
        }
    }

    public function test_the_page_shows_both_cards_and_the_table(): void
    {
        $anna = $this->makeUser(null, null, ['name' => 'Anna Alpha']);
        $this->assigned($anna, $this->ticket('2026-12-01'));
        $this->signIn('admin'); // the owner is the one viewer whose scope holds every team (T-01, paper 3.2.1)

        $this->get(route('tickets.workload'))->assertOk()
            ->assertSee('data-health-level="at_risk"', false)
            ->assertSee('data-workload-table', false)
            ->assertSee('data-assignee-row="'.$anna->id.'"', false)
            ->assertSee('data-assignee-row="unassigned"', false)
            ->assertSee('Anna Alpha');
    }

    public function test_the_health_card_prints_its_own_thresholds(): void
    {
        $this->ticket('2026-12-01');

        $this->blade('<x-tickets.health-card />')
            ->assertSee(TicketInsightService::AT_RISK_OVERDUE_PERCENT.'%', false)
            ->assertSee((string) TicketInsightService::SOON_DAYS)
            ->assertSee('data-health-row="no_deadline"', false);
    }

    public function test_the_open_card_counts_open_critical_unassigned_overdue_and_only_my_drafts(): void
    {
        $me = $this->signIn();
        $this->ticket('2026-12-01', ['priority' => Priority::Critical->value]);
        $this->ticket('2026-12-30', ['priority' => Priority::Low->value]);
        $this->assigned($me, $this->ticket(null, ['priority' => Priority::Low->value]));
        Ticket::factory()->status(TicketStatus::Draft)->create(['created_by' => $me->id]);
        Ticket::factory()->status(TicketStatus::Draft)->create(['created_by' => $this->makeUser()->id]);
        $this->ticket('2026-12-01', ['status' => TicketStatus::Resolved->value]);

        $this->assertSame(
            ['total' => 3, 'critical' => 1, 'unassigned' => 2, 'overdue' => 1, 'drafts' => 1],
            $this->service()->openCard($me),
        );
        $this->assertSame(0, $this->service()->openCard(null)['drafts']);

        $this->blade('<x-tickets.open-card />')->assertSee(route('tickets.index'), false);
    }

    public function test_the_tickets_list_links_to_the_page_only_when_the_route_exists(): void
    {
        $this->signIn();

        $this->get(route('tickets.index'))->assertOk()->assertSee(route('tickets.workload'), false);
    }
}
