<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Who sees which ticket (the role rules in docs/architecture.md, T-01 to T-04), beyond the one-request-per-role matrix:
 * the scope is a query rule (Ticket::visibleTo), the single-ticket check agrees with it, out of scope is 404
 * and visible but not allowed is 403. Counters, tabs, suggestions, files and comments live in other files
 * (see docs/architecture.md) and are not tested here.
 */
class TicketVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private QaWorld $world;

    protected function setUp(): void
    {
        parent::setUp();

        $this->world = QaWorld::build();
    }

    // ------------------------------------------------------------ the rule itself

    public function test_the_scope_and_the_single_ticket_check_always_agree(): void
    {
        $other = Ticket::factory()->create(['team_id' => $this->world->otherTeam->id]);
        $mine = Ticket::factory()->create(['team_id' => $this->world->otherTeam->id, 'created_by' => $this->world->teammate->id]);

        foreach (QaWorld::ROLES as $role) {
            $user = $this->world->actor($role);
            $visible = Ticket::query()->visibleTo($user)->pluck('id')->all();

            foreach ([$this->world->ticket, $other, $mine] as $ticket) {
                $this->assertSame(
                    in_array($ticket->id, $visible, true),
                    $ticket->canBeSeenBy($user),
                    "{$role} on {$ticket->reference}: scope and canBeSeenBy disagree",
                );
            }
        }
    }

    public function test_members_see_their_team_plus_what_they_created_are_assigned_to_or_follow_and_nothing_else(): void
    {
        $w = $this->world;
        $foreign = Ticket::factory()->create(['team_id' => $w->otherTeam->id]);
        $createdElsewhere = Ticket::factory()->create(['team_id' => $w->otherTeam->id, 'created_by' => $w->teammate->id]);
        $assignedElsewhere = Ticket::factory()->create(['team_id' => $w->otherTeam->id]);
        $assignedElsewhere->assignees()->attach($w->teammate->id);
        $followedElsewhere = Ticket::factory()->create(['team_id' => $w->otherTeam->id]);
        $followedElsewhere->followers()->attach($w->teammate->id);

        $ids = Ticket::query()->visibleTo($w->teammate)->pluck('id')->all();

        $this->assertContains($w->ticket->id, $ids);              // same team
        $this->assertContains($createdElsewhere->id, $ids);       // creator
        $this->assertContains($assignedElsewhere->id, $ids);      // assignee
        $this->assertContains($followedElsewhere->id, $ids);      // follower
        $this->assertNotContains($foreign->id, $ids);             // nothing else
    }

    public function test_a_follower_from_another_team_keeps_the_access(): void
    {
        $w = $this->world; // $w->follower is a member of the other team and follows $w->ticket (decision Q-3)

        $this->assertContains($w->ticket->id, Ticket::query()->visibleTo($w->follower)->pluck('id')->all());
        $this->actingAs($w->follower)->get(route('tickets.show', $w->ticket))->assertOk();
    }

    public function test_the_owner_sees_every_ticket_and_a_manager_only_their_own_team(): void
    {
        // Phase 2: the scope rule is one rule for everybody but the owner (paper 3.2.1). A manager works inside their
        // own team like everybody else; what a manager can DO there is what the policies widen.
        $foreign = Ticket::factory()->create(['team_id' => $this->world->otherTeam->id]);

        $this->assertContains($foreign->id, Ticket::query()->visibleTo($this->world->admin)->pluck('id')->all());
        $this->assertNotContains($foreign->id, Ticket::query()->visibleTo($this->world->pm)->pluck('id')->all());
    }

    // The read-only client role is gone with phase 2, and so is the rule that a client sees only the tickets they
    // follow. A member of the operations team sees their own team's tickets like any other staff member, which
    // test_members_see_their_team_plus_what_they_created_are_assigned_to_or_follow_and_nothing_else and
    // test_a_follower_from_another_team_keeps_the_access already assert. The customer's read-only view of one ticket
    // is the public share link (TicketShareTest), not an account.

    public function test_a_draft_keeps_its_own_rule_inside_the_scope(): void
    {
        $w = $this->world;
        $draft = Ticket::factory()->status(TicketStatus::Draft)->create(['team_id' => $w->team->id, 'created_by' => $w->creator->id]);

        $this->actingAs($w->teammate)->get(route('tickets.show', $draft))->assertForbidden(); // same team, not the creator
        $this->actingAs($w->outsider)->get(route('tickets.show', $draft))->assertNotFound();   // another team
        $this->actingAs($w->creator)->get(route('tickets.show', $draft))->assertOk();
        $this->actingAs($w->pm)->get(route('tickets.show', $draft))->assertForbidden(); // a draft is its creator's and the owner's
        $this->actingAs($w->admin)->get(route('tickets.show', $draft))->assertOk();
    }

    // ----------------------------------------------------------------- the list rows

    public function test_the_list_shows_only_visible_tickets_and_leaks_nothing_about_the_others(): void
    {
        $w = $this->world;
        $w->ticket->update(['title' => 'Visible team ticket']);
        Ticket::factory()->create(['title' => 'Secret foreign ticket', 'team_id' => $w->otherTeam->id]);

        $this->actingAs($w->teammate)->get(route('tickets.index'))->assertOk()
            ->assertSeeText('Visible team ticket')->assertDontSeeText('Secret foreign ticket');

        // the operations member sees their own team's tickets and not the technical team's
        $this->actingAs($w->outsider)->get(route('tickets.index'))->assertOk()
            ->assertSeeText('Secret foreign ticket')->assertDontSeeText('Visible team ticket');

        // and a manager is no different: their own team, not the other one
        $this->actingAs($w->pm)->get(route('tickets.index'))->assertOk()
            ->assertSeeText('Visible team ticket')->assertDontSeeText('Secret foreign ticket');

        // the owner is the one person whose list holds both
        $this->actingAs($w->admin)->get(route('tickets.index'))->assertOk()
            ->assertSeeText('Visible team ticket')->assertSeeText('Secret foreign ticket');
    }

    // test_a_client_lists_only_the_tickets_they_follow went with the client role: an operations member's list is
    // their team's tickets (test_the_list_shows_only_visible_tickets_and_leaks_nothing_about_the_others), and the
    // customer's own view of the tickets they follow is the public share link, not a list page.

    public function test_the_filters_cannot_be_used_to_reach_another_teams_tickets(): void
    {
        $w = $this->world;
        Ticket::factory()->create(['title' => 'Secret foreign ticket', 'team_id' => $w->otherTeam->id]);

        $this->actingAs($w->teammate)
            ->get(route('tickets.index', ['team_id' => $w->otherTeam->id, 'q' => 'Secret']))
            ->assertOk()->assertDontSeeText('Secret foreign ticket');
    }

    // ---------------------------------------------------- 404 outside, 403 inside

    public function test_every_ticket_url_answers_404_outside_the_scope_without_changing_anything(): void
    {
        $w = $this->world;
        $before = $w->ticket->fresh()->only(['title', 'status', 'priority', 'share_token_hash']);
        $followers = $w->ticket->followers()->pluck('users.id')->sort()->values()->all();

        foreach (['outsider', 'outsider'] as $role) {
            $this->actingAs($w->actor($role));

            foreach ([
                $this->get(route('tickets.show', $w->ticket)),
                $this->put(route('tickets.update', $w->ticket), ['title' => 'Hijacked']),
                $this->delete(route('tickets.destroy', $w->ticket)),
                $this->patch(route('tickets.status', $w->ticket), ['status' => 'in_progress']),
                $this->post(route('tickets.resolve', $w->ticket), []),
                $this->post(route('tickets.share', $w->ticket)),
                $this->delete(route('tickets.unshare', $w->ticket)),
                $this->post(route('tickets.follow', $w->ticket)),
                $this->delete(route('tickets.unfollow', $w->ticket)),
                $this->post(route('tickets.comments.store', $w->ticket), ['body' => 'hello']),
                $this->post(route('tickets.reminders.store', $w->ticket), []),
                $this->post(route('tickets.attachments.store', $w->ticket), []),
                $this->post(route('tickets.links.store', $w->ticket), []),
                $this->delete(route('links.destroy', $w->link)),
            ] as $response) {
                $response->assertNotFound();
                $this->assertStringNotContainsString($w->ticket->title, (string) $response->getContent(), "{$role}: the 404 page must not mention the ticket");
            }
        }

        $this->assertSame($before, $w->ticket->fresh()->only(['title', 'status', 'priority', 'share_token_hash']));
        $this->assertSame($followers, $w->ticket->followers()->pluck('users.id')->sort()->values()->all());
        $this->assertNull($w->ticket->fresh()->deleted_at);
        $this->assertDatabaseHas('links', ['id' => $w->link->id]);
    }

    public function test_a_visible_ticket_answers_403_for_what_the_person_may_not_do(): void
    {
        $w = $this->world; // the teammate sees the ticket (same team) but did not create it and is not assigned
        $this->actingAs($w->teammate);

        $this->get(route('tickets.show', $w->ticket))->assertOk();
        $this->put(route('tickets.update', $w->ticket), ['title' => 'x'])->assertForbidden();
        $this->delete(route('tickets.destroy', $w->ticket))->assertForbidden();
        $this->patch(route('tickets.status', $w->ticket), ['status' => 'in_progress'])->assertForbidden();
        $this->post(route('tickets.share', $w->ticket))->assertForbidden();
        $this->delete(route('links.destroy', $w->link))->assertForbidden();
        $this->post(route('tickets.comments.store', $w->ticket), ['body' => 'I can comment'])->assertSessionHasNoErrors()->assertRedirect();
    }

    // ------------------------------------------------- T-03: the project manager shares

    public function test_the_operations_manager_can_share_and_stop_sharing_the_client_link(): void
    {
        // Phase 2 ties the customer link to the team that holds the ticket: the operations manager of that team, an
        // operations member assigned to it, and the owner (TicketPolicy::manageShare). A technical manager cannot.
        $w = $this->world;
        $ticket = Ticket::factory()->create(['team_id' => $w->otherTeam->id, 'created_by' => $w->follower->id]);

        $this->actingAs($w->pm);
        $this->assertFalse($w->pm->can('share', $ticket));

        $this->actingAs($w->opsPm);
        $this->assertTrue($w->opsPm->can('share', $ticket));
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('data-share-card', false);

        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->share_token_hash);

        $this->delete(route('tickets.unshare', $ticket))->assertSessionHasNoErrors();
        $this->assertNull($ticket->fresh()->share_token_hash);
    }

    public function test_the_creator_who_is_not_assigned_still_cannot_share_and_the_assignee_still_can(): void
    {
        $w = $this->world;
        $ticket = Ticket::factory()->create(['team_id' => $w->otherTeam->id, 'created_by' => $w->follower->id]);
        $ticket->assignees()->attach($w->outsider);

        $this->actingAs($w->follower)->post(route('tickets.share', $ticket))->assertForbidden();
        $this->assertNull($ticket->fresh()->share_token_hash);

        $this->actingAs($w->outsider)->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->share_token_hash);
    }

    // ----------------------------------------------- T-04: clients do not follow alone

    // test_a_client_cannot_follow_or_unfollow_a_ticket_by_themselves went with the client role: following is the
    // same question as seeing the ticket now (TicketPolicy::follow = canSee), and the follow/unfollow pair is covered
    // by TicketTest::test_follow_and_unfollow.

    public function test_the_staff_adds_a_client_as_a_follower_and_only_then_the_client_sees_the_ticket(): void
    {
        $w = $this->world;
        $this->actingAs($w->outsider)->get(route('tickets.show', $w->ticket))->assertNotFound();

        // adding somebody from another team is the owner's move (TicketScope::mayFollow); the operations member of the
        // other team then reaches a ticket their own team does not hold, which is decision Q-3.
        $this->actingAs($w->admin)->put(route('tickets.update', $w->ticket), ['follower_ids' => [$w->outsider->id]])->assertSessionHasNoErrors();

        $this->actingAs($w->outsider)->get(route('tickets.show', $w->ticket))->assertOk();
    }
}
