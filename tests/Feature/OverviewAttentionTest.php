<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OverviewAttentionTest extends TestCase
{
    use RefreshDatabase;

    /** Explicit values: the factories pick random priorities and due dates. */
    private function quietTicket(array $attributes = []): Ticket
    {
        // the test's own team: a manager's overview only counts what their team holds (paper 3.2.1)
        return Ticket::factory()->create($attributes + ['team_id' => $this->defaultTeam()->id, 'priority' => Priority::Low, 'due_date' => now()->addDays(30)]);
    }

    private function quietTask(array $attributes = []): Task
    {
        return Task::factory()->create($attributes + ['team_id' => $this->defaultTeam()->id, 'priority' => Priority::Low, 'due_date' => now()->addDays(30)->toDateString()]);
    }

    /** The HTML of one tab panel (panels are rendered in the order tickets, tasks, blocked). */
    private function panel(string $html, string $name): string
    {
        $start = strpos($html, 'data-attn-panel="'.$name.'"');
        $this->assertNotFalse($start, "panel $name is missing");

        $next = strpos($html, 'data-attn-panel="', $start + 10);

        return $next === false ? substr($html, $start) : substr($html, $start, $next - $start);
    }

    public function test_the_card_has_three_tabs_with_their_counts(): void
    {
        $this->signIn('projectManager');
        $this->quietTicket(['priority' => Priority::Critical]);
        $this->quietTask(['due_date' => now()->subDay()->toDateString()]);
        $this->quietTask(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting for vendor']);
        $this->quietTask(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting for legal']);

        $this->get(route('overview'))->assertOk()
            ->assertSee('data-attn-tab="tickets"', false)->assertSee('data-attn-tab="tasks"', false)->assertSee('data-attn-tab="blocked"', false)
            ->assertSee('data-attn-count="tickets">1<', false)
            ->assertSee('data-attn-count="tasks">1<', false)
            ->assertSee('data-attn-count="blocked">2<', false);
    }

    public function test_each_item_is_listed_in_its_own_tab_only(): void
    {
        $this->signIn('projectManager');
        $this->quietTicket(['title' => 'Critical ticket here', 'priority' => Priority::Critical]);
        $this->quietTicket(['title' => 'Calm ticket here']);
        $this->quietTask(['title' => 'Late task here', 'due_date' => now()->subDays(2)->toDateString()]);
        $this->quietTask(['title' => 'Blocked and late task', 'status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting for vendor', 'due_date' => now()->subDays(5)->toDateString()]);
        $this->quietTask(['title' => 'Calm task here']);

        $html = $this->get(route('overview'))->assertOk()->getContent();
        $tickets = $this->panel($html, 'tickets');
        $tasks = $this->panel($html, 'tasks');
        $blocked = $this->panel($html, 'blocked');

        $this->assertStringContainsString('Critical ticket here', $tickets);
        $this->assertStringNotContainsString('Calm ticket here', $html);
        $this->assertStringContainsString('Late task here', $tasks);
        $this->assertStringNotContainsString('Blocked and late task', $tasks, 'a blocked task is not repeated in the tasks tab');
        $this->assertStringContainsString('Blocked and late task', $blocked);
        $this->assertStringContainsString('Waiting for vendor', $blocked);
        $this->assertStringNotContainsString('Calm task here', $html);
    }

    public function test_finished_work_is_never_listed(): void
    {
        $this->signIn('projectManager');
        Ticket::factory()->resolved()->create(['title' => 'Resolved critical ticket', 'priority' => Priority::Critical]);
        $this->quietTask(['title' => 'Completed late task', 'status' => TaskStatus::Completed, 'due_date' => now()->subDay()->toDateString()]);
        $this->quietTask(['title' => 'Cancelled late task', 'status' => TaskStatus::Cancelled, 'due_date' => now()->subDay()->toDateString()]);

        $this->get(route('overview'))->assertOk()
            ->assertDontSee('Resolved critical ticket')->assertDontSee('Completed late task')->assertDontSee('Cancelled late task');
    }

    public function test_every_tab_has_an_empty_state_when_nothing_needs_attention(): void
    {
        $this->signIn();

        $html = $this->get(route('overview'))->assertOk()->assertSee('data-attn-default="tickets"', false)->getContent();

        foreach (['tickets', 'tasks', 'blocked'] as $tab) {
            $this->assertStringContainsString(__('ui.overview.all_clear'), $this->panel($html, $tab));
        }
    }

    public function test_the_first_tab_with_content_opens_first(): void
    {
        $this->signIn('projectManager');
        $this->quietTask(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting for vendor']);

        $this->get(route('overview'))->assertOk()->assertSee('data-attn-default="blocked"', false);
    }

    public function test_a_tab_shows_at_most_six_rows_but_its_badge_shows_the_real_total(): void
    {
        $this->signIn();
        foreach (range(1, 8) as $i) {
            $this->quietTicket(['title' => "Critical number $i", 'priority' => Priority::Critical]);
        }

        $html = $this->get(route('overview'))->assertOk()->assertSee('data-attn-count="tickets">8<', false)->getContent();

        $this->assertSame(6, substr_count($this->panel($html, 'tickets'), 'data-row="ticket"'));
        $this->assertStringContainsString(__('overview.attention.showing', ['shown' => 6, 'total' => 8]), $html);
    }

    public function test_rows_link_to_the_ticket_or_the_task(): void
    {
        $this->signIn('projectManager');
        $ticket = $this->quietTicket(['priority' => Priority::Critical]);
        $task = $this->quietTask(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting']);

        $this->get(route('overview'))->assertOk()
            ->assertSee(route('tickets.show', $ticket), false)->assertSee(route('tasks.show', $task), false);
    }

    public function test_the_card_is_translated_and_rtl_in_arabic(): void
    {
        $this->signIn('projectManager')->update(['locale' => 'ar']);
        $this->quietTask(['status' => TaskStatus::Blocked, 'blocked_reason' => 'Waiting']);

        $html = $this->get(route('overview'))->assertOk()->assertSee('dir="rtl"', false)->getContent();

        $this->assertStringContainsString(__('overview.attention.hint_blocked', [], 'ar'), $this->panel($html, 'blocked'));
        $this->assertStringContainsString(__('overview.attention.hint_tickets', [], 'ar'), $this->panel($html, 'tickets'));
    }

    public function test_the_role_query_string_still_only_filters_the_workload_card(): void
    {
        $this->signIn('projectManager');
        $this->quietTicket(['title' => 'Critical for everyone', 'priority' => Priority::Critical]);

        $this->get(route('overview', ['role' => 'admin']))->assertOk()->assertSee('Critical for everyone');
    }
}
