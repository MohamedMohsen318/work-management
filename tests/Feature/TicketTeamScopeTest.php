<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketCategory;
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
            'category' => TicketCategory::Bug->value,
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

        $this->actingAs($this->w->follower)
            ->post(route('tickets.store'), $this->payload($this->w->team, [$this->w->teammate->id]))
            ->assertSessionHasErrors('team_id');

        $this->assertSame($before, $this->ticketCount());
    }

    public function test_a_member_creates_a_ticket_in_their_own_team(): void
    {
        $before = $this->ticketCount();

        $this->actingAs($this->w->follower)
            ->post(route('tickets.store'), $this->payload($this->w->otherTeam, [$this->w->outsider->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($before + 1, $this->ticketCount());
    }

    public function test_the_owner_and_the_operations_manager_may_create_in_any_team(): void
    {
        // Phase 2 made intake an operations function: the technical manager no longer creates a ticket at all.
        foreach (['admin', 'ops_pm'] as $role) {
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
        // The owner creates in any team; an operations member creates in their own. Both are refused the moment the
        // list holds somebody from the other team (paper 3.2).
        $cases = [
            'owner, technical team' => [$this->w->admin, $this->w->team, $this->w->teammate, $this->w->outsider],
            'operations member, operations team' => [$this->w->follower, $this->w->otherTeam, $this->w->outsider, $this->w->teammate],
        ];

        foreach ($cases as $label => [$actor, $team, $own, $foreign]) {
            $before = $this->ticketCount();

            $this->actingAs($actor)
                ->post(route('tickets.store'), $this->payload($team, [$own->id, $foreign->id]))
                ->assertSessionHasErrors('assignee_ids');

            $this->assertSame($before, $this->ticketCount(), $label);
        }
    }

    public function test_an_account_from_another_team_or_an_inactive_account_cannot_be_assigned(): void
    {
        $inactive = User::factory()->inactive()->create(['team_id' => $this->w->otherTeam->id]);
        $before = $this->ticketCount();

        $this->actingAs($this->w->follower)
            ->post(route('tickets.store'), $this->payload($this->w->otherTeam, [$this->w->teammate->id]))
            ->assertSessionHasErrors('assignee_ids');

        $this->actingAs($this->w->follower)
            ->post(route('tickets.store'), $this->payload($this->w->otherTeam, [$inactive->id]))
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

    public function test_the_owner_moves_a_ticket_only_together_with_assignees_that_fit_the_new_team(): void
    {
        // Two things moved in phase 2. The edit form is the owner's: a manager works inside the team that already
        // holds the ticket. And a move to a team of the other KIND is a handoff, which is its own flow with a note
        // (TicketWorkflowService, HandoffRoundTripTest); the edit form moves a ticket between teams of the same kind.
        $ticket = $this->w->ticket;
        $otherTech = Team::factory()->create(['kind' => 'technical']);
        $colleague = User::factory()->create(['team_id' => $otherTech->id, 'role' => 'technical_team_member']);

        $this->actingAs($this->w->admin)
            ->put(route('tickets.update', $ticket), ['team_id' => $otherTech->id])
            ->assertSessionHasErrors('team_id'); // the current assignee belongs to the old team
        $this->assertSame($this->w->team->id, $ticket->fresh()->team_id);

        $this->put(route('tickets.update', $ticket), ['team_id' => $otherTech->id, 'assignee_ids' => [$this->w->teammate->id]])
            ->assertSessionHasErrors('assignee_ids'); // still the wrong team
        $this->assertSame($this->w->team->id, $ticket->fresh()->team_id);

        $this->put(route('tickets.update', $ticket), ['team_id' => $otherTech->id, 'assignee_ids' => [$colleague->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($otherTech->id, $ticket->fresh()->team_id);
        $this->assertSame([$colleague->id], $ticket->assignees()->pluck('users.id')->all());
    }

    public function test_editing_other_fields_keeps_an_assignee_who_was_already_on_the_ticket(): void
    {
        $legacy = Ticket::factory()->create(['team_id' => $this->w->otherTeam->id, 'created_by' => $this->w->outsider->id]);
        $legacy->assignees()->attach($this->w->assignee->id); // from the other team: it was there before the rule

        $this->actingAs($this->w->assignee)
            ->put(route('tickets.update', $legacy), ['title' => 'Renamed', 'team_id' => $this->w->otherTeam->id, 'assignee_ids' => [$this->w->assignee->id]])
            ->assertSessionHasNoErrors();

        $this->put(route('tickets.update', $legacy), ['assignee_ids' => [$this->w->assignee->id, $this->w->teammate->id]])
            ->assertSessionHasErrors('assignee_ids'); // a NEW person must belong to the ticket's team

        $this->assertSame('Renamed', $legacy->fresh()->title);
    }

    // ------------------------------------------------------------------ followers

    public function test_a_member_adds_a_colleague_of_their_team_as_a_follower_but_not_one_of_another_team(): void
    {
        $foreignColleague = User::factory()->create(['team_id' => $this->w->otherTeam->id]);
        $ticket = $this->w->ticket;

        $this->actingAs($this->w->assignee)
            ->put(route('tickets.update', $ticket), ['follower_ids' => [$this->w->teammate->id, $foreignColleague->id]])
            ->assertSessionHasErrors('follower_ids');

        $this->put(route('tickets.update', $ticket), ['follower_ids' => [$this->w->teammate->id]])
            ->assertSessionHasNoErrors();

        $this->assertTrue($ticket->followers()->whereKey($this->w->teammate->id)->exists());
        $this->assertFalse($ticket->followers()->whereKey($foreignColleague->id)->exists());
    }

    public function test_an_inactive_account_cannot_be_added_as_a_follower_and_an_existing_follower_stays(): void
    {
        $inactive = User::factory()->inactive()->create(['team_id' => $this->w->team->id]);
        $ticket = $this->w->ticket;

        $this->actingAs($this->w->assignee)
            ->put(route('tickets.update', $ticket), ['follower_ids' => [$inactive->id]])
            ->assertSessionHasErrors('follower_ids');

        // the follower from another team already follows the ticket (target rule Q-3): saving the list keeps them
        $this->put(route('tickets.update', $ticket), ['follower_ids' => [$this->w->follower->id, $this->w->follower->id]])
            ->assertSessionHasNoErrors();
        $this->assertTrue($ticket->followers()->whereKey($this->w->follower->id)->exists());
    }

    public function test_the_owner_may_add_any_active_account_as_a_follower(): void
    {
        // A manager adds people of their own team or of the ticket's team; adding somebody from the other side is the
        // owner's (paper 3.2, TicketScope::mayFollow).
        $foreignColleague = User::factory()->create(['team_id' => $this->w->otherTeam->id]);

        $this->actingAs($this->w->admin)
            ->put(route('tickets.update', $this->w->ticket), ['follower_ids' => [$foreignColleague->id]])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->w->ticket->followers()->whereKey($foreignColleague->id)->exists());
    }

    // ------------------------------------------------------------------ the lists the screens offer

    /** Names that make it obvious which team a person or a team comes from on the page. */
    private function names(): void
    {
        $this->w->outsider->update(['name' => 'Tamer Teammate']);   // the operations team, which is the actor's team
        $this->w->team->update(['name' => 'Hidden Other Team']);     // the technical team
        User::factory()->create(['name' => 'Zed Bystander', 'team_id' => $this->w->team->id]);
        User::factory()->create(['name' => 'Zed Foreign Colleague', 'team_id' => $this->w->team->id]);
    }

    public function test_a_member_does_not_see_other_teams_people_or_teams_in_the_forms_and_filters(): void
    {
        $this->names();
        $this->actingAs($this->w->follower);

        // The create form is the operations member's own: their team's people, nobody else's, and no other team to
        // pick. The index offers the same people in its filters. The ticket page is not part of this: it belongs to
        // the team that holds the ticket, so it names that team and its members by design.
        $this->get(route('tickets.create'))->assertOk()
            ->assertSee('Tamer Teammate')
            ->assertDontSee('Zed Bystander')
            ->assertDontSee('Zed Foreign Colleague')
            ->assertDontSee('Hidden Other Team');

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('Tamer Teammate')
            ->assertDontSee('Zed Bystander')
            ->assertDontSee('Zed Foreign Colleague');
    }

    public function test_the_owner_sees_every_team_and_person_in_the_lists(): void
    {
        $this->names();

        $this->actingAs($this->w->admin)->get(route('tickets.create'))->assertOk()
            ->assertSee('Zed Bystander')
            ->assertSee('Zed Foreign Colleague')
            ->assertSee('Hidden Other Team');
    }

    public function test_the_assignee_picker_offers_only_the_teams_people(): void
    {
        $this->w->teammate->update(['name' => 'Other Team Name']);

        foreach (['follower', 'ops_pm'] as $role) {
            $html = $this->actingAs($this->w->actor($role))->get(route('tickets.create'))->assertOk()->getContent();
            $this->assertStringNotContainsString('Other Team Name', $this->assigneesBlock((string) $html), $role);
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
