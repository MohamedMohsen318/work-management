<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\OverviewService;
use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Search and the dashboard read tickets through Ticket::visibleTo(viewer): a member does not see another team's
 * tickets, somebody who follows a ticket sees that one ticket, and the owner sees everything.
 *
 * Every ticket is created by the owner, so no factory-made stranger changes the workload card.
 */
class SearchOverviewTicketScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $a;

    private Team $b;

    private User $member;

    private User $owner;

    private User $stranger;

    private Team $c;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Team::factory()->create();
        $this->b = Team::factory()->create();
        $this->c = Team::factory()->create();
        $this->member = $this->makeUser(null, $this->a);
        // Phase 2: the owner is the one viewer outside the scope rule; a manager sees their own team like everybody
        // else. The read-only client is gone, so the person who sees nothing is a member of a team with no tickets in
        // this scenario, and the person who sees one ticket is that outsider following it (decision Q-3).
        $this->owner = $this->makeUser('admin', $this->a);
        $this->stranger = $this->makeUser(null, $this->c);
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(Team $team, array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + ['team_id' => $team->id, 'created_by' => $this->owner->id]);
    }

    /** @return array<string, mixed> */
    private function search(string $term, User $viewer): array
    {
        return app(SearchService::class)->search($term, $viewer);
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

    // ---------------------------------------------------------------- search

    public function test_a_member_finds_nothing_for_a_word_that_exists_only_in_another_teams_ticket(): void
    {
        $this->ticket($this->b, ['title' => 'Quokkazone outage in billing']);
        $this->ticket($this->a, ['title' => 'Pelicanrun retry in billing']);

        $result = $this->search('Quokkazone', $this->member);

        $this->assertSame(0, $result['tickets']['total']);
        $this->assertCount(0, $result['tickets']['items']);
        $this->assertSame(0, $result['total']);

        $this->actingAs($this->member)->get(route('search', ['q' => 'Quokkazone']))->assertOk()
            ->assertSee('data-search-total="0"', false)
            ->assertDontSee('Quokkazone outage in billing');

        // Control: the member's own team is still searchable, so the empty result above is the scope and not a broken search.
        $this->assertSame(1, $this->search('Pelicanrun', $this->member)['tickets']['total']);
    }

    public function test_a_client_finds_only_the_tickets_they_follow(): void
    {
        $followed = $this->ticket($this->a, ['title' => 'Harborlight followed request']);
        $this->ticket($this->a, ['title' => 'Harborlight same team request']);
        $this->ticket($this->b, ['title' => 'Harborlight other team request']);
        $followed->followers()->attach($this->stranger->id);

        $result = $this->search('Harborlight', $this->stranger);

        $this->assertSame(1, $result['tickets']['total']);
        $this->assertSame([$followed->id], $result['tickets']['items']->pluck('id')->all());

        $this->actingAs($this->stranger)->get(route('search', ['q' => 'Harborlight']))->assertOk()
            ->assertSee('Harborlight followed request')
            ->assertDontSee('Harborlight same team request')
            ->assertDontSee('Harborlight other team request');
    }

    public function test_a_client_who_follows_nothing_finds_no_tickets(): void
    {
        $this->ticket($this->a, ['title' => 'Lanternword in the client team']);

        $this->assertSame(0, $this->search('Lanternword', $this->stranger)['tickets']['total']);
    }

    public function test_a_project_manager_and_an_admin_still_find_tickets_of_every_team(): void
    {
        $this->ticket($this->a, ['title' => 'Crestword in team a']);
        $this->ticket($this->b, ['title' => 'Crestword in team b']);
        $admin = $this->makeUser('admin', $this->b);

        foreach ([$this->owner, $admin] as $viewer) {
            $this->assertSame(2, $this->search('Crestword', $viewer)['tickets']['total']);
        }

        $this->actingAs($this->owner)->get(route('search', ['q' => 'Crestword']))->assertOk()
            ->assertSee('Crestword in team a')->assertSee('Crestword in team b');
    }

    // -------------------------------------------------------------- overview

    public function test_the_stat_cards_count_only_the_tickets_the_viewer_may_see(): void
    {
        $overdue = ['status' => TicketStatus::InProgress, 'due_date' => now()->subDays(2)];

        $followed = $this->ticket($this->a, ['due_date' => now()->addDays(20)]);
        $this->ticket($this->a, $overdue);
        $this->ticket($this->b, ['due_date' => now()->addDays(20)]);
        $this->ticket($this->b, ['due_date' => now()->addDays(20)]);
        $this->ticket($this->b, $overdue);

        $stats = fn (User $viewer): array => $this->summary($viewer)['stats'];

        // Member: team A only (2 open, 1 of them overdue).
        $this->assertSame(2, $stats($this->member)['open_tickets']['value']);
        $this->assertSame(1, $stats($this->member)['overdue']['value']);

        // Project manager: everything (5 open, 2 overdue).
        $this->assertSame(5, $stats($this->owner)['open_tickets']['value']);
        $this->assertSame(2, $stats($this->owner)['overdue']['value']);

        // Client: nothing until they follow a ticket, then only that ticket.
        $this->assertSame(0, $stats($this->stranger)['open_tickets']['value']);
        $followed->followers()->attach($this->stranger->id);
        $this->assertSame(1, $stats($this->stranger)['open_tickets']['value']);
        $this->assertSame(0, $stats($this->stranger)['overdue']['value']);
    }

    public function test_the_week_ago_baselines_use_the_same_scope(): void
    {
        $moment = now()->subDays(7);
        $old = ['created_at' => now()->subDays(10), 'due_date' => now()->subDays(8)];
        $this->ticket($this->a, $old);
        $this->ticket($this->b, $old);

        $this->assertSame(1, $this->privately('openTicketsAt', $moment, $this->member));
        $this->assertSame(2, $this->privately('openTicketsAt', $moment, $this->owner));
        $this->assertSame(0, $this->privately('openTicketsAt', $moment, $this->stranger));

        $this->assertSame(1, $this->privately('overdueAt', $moment, $this->member));
        $this->assertSame(2, $this->privately('overdueAt', $moment, $this->owner));
        $this->assertSame(0, $this->privately('overdueAt', $moment, $this->stranger));
    }

    public function test_the_needs_attention_ticket_tab_lists_only_visible_tickets(): void
    {
        $this->ticket($this->a, ['priority' => Priority::Critical]);
        $this->ticket($this->b, ['priority' => Priority::Critical]);

        $tickets = fn (User $viewer): array => $this->summary($viewer)['attention']['tickets'];

        $this->assertSame(1, $tickets($this->member)['total']);
        $this->assertSame(1, $tickets($this->member)['items']->count());
        $this->assertSame(2, $tickets($this->owner)['total']);
        $this->assertSame(0, $tickets($this->stranger)['total']);
    }

    public function test_the_workload_card_counts_only_the_tickets_the_viewer_may_see(): void
    {
        $other = $this->makeUser(null, $this->b);
        $this->ticket($this->b)->assignees()->attach($other->id);
        $this->ticket($this->b)->followers()->attach($other->id);

        $row = fn (User $viewer): ?User => $this->summary($viewer)['workload']->firstWhere('id', $other->id);

        // $other belongs to team B, the member to team A: neither the person nor their numbers may reach the member.
        $this->assertNull($row($this->member));
        $this->assertNotContains($other->id, $this->summary($this->member)['workload']->pluck('id')->all());
        $this->assertSame(0, $this->summary($this->member)['workload']->firstWhere('id', $this->member->id)?->tickets_count);

        $this->assertSame(1, $row($this->owner)->tickets_count);
        $this->assertSame(1, $row($this->owner)->followed_count);
    }
}
