<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Team, assignee and follower limits of tickets (create and edit), and the lists the screens offer.
 * Admins and project managers use the existing canManageProjects() and are not limited to a team.
 */
class TicketTeamScopeTest extends TestCase
{
    use RefreshDatabase;

    private QaWorld $w;

    protected function setUp(): void
    {
        parent::setUp();

        $this->w = QaWorld::build();
    }

    /** @param list<int> $assignees @return array<string, mixed> */
    private function payload(Team $team, array $assignees, array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Scoped ticket',
            'description' => 'Something is not working.',
            'team_id' => $team->id,
            'category_id' => Category::factory()->create()->id,
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            'assignee_ids' => $assignees,
        ];
    }

    private function ticketCount(): int
    {
        return Ticket::query()->count();
    }

    // ------------------------------------------------------------------ create: team

    public function test_a_member_cannot_create_a_ticket_in_a_team_they_do_not_belong_to(): void
    {
        $before = $this->ticketCount();

        $this->actingAs($this->w->creator)
            ->post(route('tickets.store'), $this->payload($this->w->otherTeam, [$this->w->outsider->id]))
            ->assertSessionHasErrors('team_id');

        $this->assertSame($before, $this->ticketCount());
    }

    public function test_a_member_creates_a_ticket_in_their_own_team(): void
    {
        $before = $this->ticketCount();

        $this->actingAs($this->w->creator)
            ->post(route('tickets.store'), $this->payload($this->w->team, [$this->w->teammate->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($before + 1, $this->ticketCount());
    }

    public function test_admins_and_project_managers_may_create_in_any_team(): void
    {
        foreach (['admin', 'pm'] as $role) {
            $before = $this->ticketCount();

            $this->actingAs($this->w->actor($role))
                ->post(route('tickets.store'), $this->payload($this->w->otherTeam, [$this->w->outsider->id]))
                ->assertSessionHasNoErrors();

            $this->assertSame($before + 1, $this->ticketCount(), $role);
        }
    }

    // ------------------------------------------------------------------ create: assignees

    public function test_an_assignee_from_another_team_is_refused_for_everyone(): void
    {
        foreach (['creator', 'pm', 'admin'] as $role) {
            $before = $this->ticketCount();

            $this->actingAs($this->w->actor($role))
                ->post(route('tickets.store'), $this->payload($this->w->team, [$this->w->teammate->id, $this->w->outsider->id]))
                ->assertSessionHasErrors('assignee_ids');

            $this->assertSame($before, $this->ticketCount(), $role);
        }
    }

    public function test_a_client_or_an_inactive_account_cannot_be_assigned(): void
    {
        $inactive = User::factory()->inactive()->create(['team_id' => $this->w->team->id]);
        $before = $this->ticketCount();

        $this->actingAs($this->w->creator)
            ->post(route('tickets.store'), $this->payload($this->w->team, [$this->w->stakeholder->id]))
            ->assertSessionHasErrors('assignee_ids');

        $this->actingAs($this->w->creator)
            ->post(route('tickets.store'), $this->payload($this->w->team, [$inactive->id]))
            ->assertSessionHasErrors();

        $this->assertSame($before, $this->ticketCount());
    }

    // ------------------------------------------------------------------ edit

    public function test_a_member_cannot_move_a_ticket_to_a_team_outside_their_scope(): void
    {
        $this->actingAs($this->w->assignee)
            ->put(route('tickets.update', $this->w->ticket), ['team_id' => $this->w->otherTeam->id, 'assignee_ids' => [$this->w->outsider->id]])
            ->assertSessionHasErrors('team_id');

        $this->assertSame($this->w->team->id, $this->w->ticket->fresh()->team_id);
        $this->assertSame([$this->w->assignee->id], $this->w->ticket->assignees()->pluck('users.id')->all());
    }

    public function test_a_manager_moves_a_ticket_only_together_with_assignees_that_fit_the_new_team(): void
    {
        $ticket = $this->w->ticket;

        $this->actingAs($this->w->pm)
            ->put(route('tickets.update', $ticket), ['team_id' => $this->w->otherTeam->id])
            ->assertSessionHasErrors('team_id'); // the current assignee belongs to the old team
        $this->assertSame($this->w->team->id, $ticket->fresh()->team_id);

        $this->put(route('tickets.update', $ticket), ['team_id' => $this->w->otherTeam->id, 'assignee_ids' => [$this->w->teammate->id]])
            ->assertSessionHasErrors('assignee_ids'); // still the wrong team
        $this->assertSame($this->w->team->id, $ticket->fresh()->team_id);

        $this->put(route('tickets.update', $ticket), ['team_id' => $this->w->otherTeam->id, 'assignee_ids' => [$this->w->outsider->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->w->otherTeam->id, $ticket->fresh()->team_id);
        $this->assertSame([$this->w->outsider->id], $ticket->assignees()->pluck('users.id')->all());
    }

    public function test_editing_other_fields_keeps_an_assignee_who_was_already_on_the_ticket(): void
    {
        $legacy = Ticket::factory()->create(['team_id' => $this->w->otherTeam->id, 'created_by' => $this->w->outsider->id]);
        $legacy->assignees()->attach($this->w->assignee->id); // from the other team: it was there before the rule

        $this->actingAs($this->w->outsider)
            ->put(route('tickets.update', $legacy), ['title' => 'Renamed', 'team_id' => $this->w->otherTeam->id, 'assignee_ids' => [$this->w->assignee->id]])
            ->assertSessionHasNoErrors();

        $this->put(route('tickets.update', $legacy), ['assignee_ids' => [$this->w->assignee->id, $this->w->teammate->id]])
            ->assertSessionHasErrors('assignee_ids'); // a NEW person must belong to the ticket's team

        $this->assertSame('Renamed', $legacy->fresh()->title);
    }

    // ------------------------------------------------------------------ followers

    public function test_a_member_adds_a_client_of_their_team_as_a_follower_but_not_one_of_another_team(): void
    {
        $foreignClient = User::factory()->stakeholder()->create(['team_id' => $this->w->otherTeam->id]);
        $ticket = $this->w->ticket;

        $this->actingAs($this->w->creator)
            ->put(route('tickets.update', $ticket), ['follower_ids' => [$this->w->clientFollower->id, $foreignClient->id]])
            ->assertSessionHasErrors('follower_ids');

        $this->put(route('tickets.update', $ticket), ['follower_ids' => [$this->w->clientFollower->id, $this->w->stakeholder->id]])
            ->assertSessionHasNoErrors();

        $this->assertTrue($ticket->followers()->whereKey($this->w->stakeholder->id)->exists());
        $this->assertFalse($ticket->followers()->whereKey($foreignClient->id)->exists());
    }

    public function test_an_inactive_account_cannot_be_added_as_a_follower_and_an_existing_follower_stays(): void
    {
        $inactive = User::factory()->inactive()->create(['team_id' => $this->w->team->id]);
        $ticket = $this->w->ticket;

        $this->actingAs($this->w->creator)
            ->put(route('tickets.update', $ticket), ['follower_ids' => [$inactive->id]])
            ->assertSessionHasErrors('follower_ids');

        // the follower from another team already follows the ticket (target rule Q-3): saving the list keeps them
        $this->put(route('tickets.update', $ticket), ['follower_ids' => [$this->w->follower->id, $this->w->clientFollower->id]])
            ->assertSessionHasNoErrors();
        $this->assertTrue($ticket->followers()->whereKey($this->w->follower->id)->exists());
    }

    public function test_a_manager_may_add_any_active_account_as_a_follower(): void
    {
        $foreignClient = User::factory()->stakeholder()->create(['team_id' => $this->w->otherTeam->id]);

        $this->actingAs($this->w->pm)
            ->put(route('tickets.update', $this->w->ticket), ['follower_ids' => [$foreignClient->id]])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->w->ticket->followers()->whereKey($foreignClient->id)->exists());
    }

    // ------------------------------------------------------------------ the lists the screens offer

    private function names(): void
    {
        $this->w->teammate->update(['name' => 'Tamer Teammate']);
        $this->w->otherTeam->update(['name' => 'Hidden Other Team']);
        User::factory()->create(['name' => 'Zed Bystander', 'team_id' => $this->w->otherTeam->id]);
        User::factory()->stakeholder()->create(['name' => 'Zed Foreign Client', 'team_id' => $this->w->otherTeam->id]);
    }

    public function test_a_member_does_not_see_other_teams_people_or_teams_in_the_forms_and_filters(): void
    {
        $this->names();
        $this->actingAs($this->w->creator);

        foreach ([route('tickets.create'), route('tickets.show', $this->w->ticket), route('tickets.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Tamer Teammate')
                ->assertDontSee('Zed Bystander')
                ->assertDontSee('Zed Foreign Client')
                ->assertDontSee('Hidden Other Team');
        }
    }

    public function test_a_manager_sees_every_team_and_person_in_the_lists(): void
    {
        $this->names();

        $this->actingAs($this->w->pm)->get(route('tickets.create'))->assertOk()
            ->assertSee('Zed Bystander')
            ->assertSee('Zed Foreign Client')
            ->assertSee('Hidden Other Team');
    }

    public function test_the_assignee_picker_never_offers_clients(): void
    {
        $this->w->stakeholder->update(['name' => 'Client Only Name']);

        foreach (['creator', 'pm'] as $role) {
            $html = $this->actingAs($this->w->actor($role))->get(route('tickets.create'))->assertOk()->getContent();
            $this->assertStringNotContainsString('Client Only Name', $this->assigneesBlock((string) $html), $role);
        }
    }

    /** The part of the create page that holds the assignee options (it comes before the followers block). */
    private function assigneesBlock(string $html): string
    {
        $start = strpos($html, 'assignee_ids');
        $end = $start === false ? false : strpos($html, 'follower_ids', $start);

        $this->assertNotFalse($start, 'the assignee field is on the page');
        $this->assertNotFalse($end, 'the follower field follows it');

        return substr($html, (int) $start, (int) $end - (int) $start);
    }
}
