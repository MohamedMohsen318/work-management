<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ResolutionResult;
use App\Enums\TicketActivityAction;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Events\UserAssigned;
use App\Events\WorkItemStatusChanged;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Rules\InvalidStatusTransitionException;
use App\Services\Tech\Tickets\TicketService;
use App\Services\Tech\Tickets\TicketStatusCardsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Tickets backlog item 2: Draft and Archived as real statuses. */
class TicketDraftArchiveTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function draftPayload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Half written ticket',
            'team_id' => auth()->user()?->team_id ?? Team::factory()->create()->id, // a member works in their own team
            'category' => TicketCategory::Bug->value,
            'priority' => 'high',
            'draft' => '1',
        ];
    }

    private function draft(User $creator, array $attributes = []): Ticket
    {
        return Ticket::factory()->status(TicketStatus::Draft)->create($attributes + ['created_by' => $creator->id]);
    }

    private function archived(array $attributes = []): Ticket
    {
        return Ticket::factory()->resolved()->status(TicketStatus::Archived)->create($attributes);
    }

    // ------------------------------------------------------------------ drafts

    public function test_a_draft_needs_only_title_team_category_and_priority_and_notifies_nobody(): void
    {
        $actor = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $actor->team);
        Event::fake([UserAssigned::class]);

        $this->post(route('tickets.store'), $this->draftPayload(['assignee_ids' => [$assignee->id]]))->assertSessionHasNoErrors();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame(TicketStatus::Draft, $ticket->status);
        $this->assertSame('', $ticket->description);
        $this->assertNull($ticket->due_date);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'to_status' => 'draft', 'to_workflow_owner' => null, 'action' => 'status_changed']);
        Event::assertNotDispatched(UserAssigned::class);
        $this->get(route('tickets.show', $ticket))->assertOk();
    }

    public function test_a_normal_ticket_still_requires_description_due_date_and_assignee(): void
    {
        $this->signInIntake();

        $this->post(route('tickets.store'), $this->draftPayload(['draft' => '0']))
            ->assertSessionHasErrors(['description', 'due_date', 'assignee_ids']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_a_draft_still_needs_a_title(): void
    {
        $this->signInIntake();

        $this->post(route('tickets.store'), $this->draftPayload(['title' => '']))->assertSessionHasErrors('title');
    }

    public function test_a_draft_is_private_to_its_creator_and_the_owner(): void
    {
        $creator = $this->makeUser();
        $draft = $this->draft($creator);

        // Same team: the draft is inside the stranger's scope and the draft rule answers 403. Another team never sees it exist: 404.
        $this->actingAs($this->makeUser(null, $draft->team))->get(route('tickets.show', $draft))->assertForbidden();
        $this->actingAs($this->makeUser())->get(route('tickets.show', $draft))->assertNotFound();
        $this->actingAs($creator)->get(route('tickets.show', $draft))->assertOk();
        // Phase 2: a draft belongs to its creator and the owner. The project manager who is not the creator does not.
        $this->actingAs($this->makeUser('admin'))->get(route('tickets.show', $draft))->assertOk();
        $this->actingAs($this->makeUser('projectManager', $draft->team))->get(route('tickets.show', $draft))->assertForbidden();
    }

    public function test_drafts_stay_out_of_the_default_list_and_each_person_only_lists_their_own(): void
    {
        $me = $this->signIn();
        $this->draft($me, ['title' => 'My own draft title']);
        $this->draft($this->makeUser(), ['title' => 'Someone elses draft']);
        Ticket::factory()->create(['title' => 'Plain open ticket']);

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('Plain open ticket')->assertDontSee('My own draft title')->assertDontSee('Someone elses draft');

        $this->get(route('tickets.index', ['status' => 'draft']))->assertOk()
            ->assertSee('My own draft title')->assertDontSee('Someone elses draft')->assertDontSee('Plain open ticket');
    }

    public function test_drafts_and_archived_tickets_are_not_open_work(): void
    {
        $this->draft($this->makeUser(), ['due_date' => now()->subDay()]);
        $this->archived(['due_date' => now()->subDay()]);
        Ticket::factory()->status(TicketStatus::InProgress)->create(['due_date' => now()->subDay()]);

        $this->assertSame(1, Ticket::query()->open()->count());
        $this->assertSame(1, Ticket::query()->overdue()->count());
        $this->assertFalse($this->draft($this->makeUser(), ['due_date' => now()->subDay()])->isOverdue());
    }

    public function test_publishing_an_incomplete_draft_is_refused_and_nothing_changes(): void
    {
        $user = $this->signInIntake();
        $draft = $this->draft($user, ['description' => '', 'due_date' => null]);

        $this->from(route('tickets.show', $draft))->patch(route('tickets.status', $draft), ['status' => 'open'])
            ->assertRedirect(route('tickets.show', $draft))->assertSessionHas('error');

        $this->assertSame(TicketStatus::Draft, $draft->fresh()->status);
        $this->assertSame(0, TicketActivity::query()->whereNotNull('to_status')->count());
    }

    public function test_publishing_a_complete_draft_opens_it_and_tells_the_assignees(): void
    {
        $user = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $user->team);
        $draft = $this->draft($user);
        $draft->assignees()->attach($assignee->id);
        Event::fake([UserAssigned::class, WorkItemStatusChanged::class]);

        $this->patch(route('tickets.status', $draft), ['status' => 'open'])->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Open, $draft->fresh()->status);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $draft->id, 'from_status' => 'draft', 'to_status' => 'open', 'to_workflow_owner' => 'operations', 'action' => 'status_changed']);
        Event::assertDispatched(UserAssigned::class, fn (UserAssigned $event): bool => $event->assignee->is($assignee));
        Event::assertNotDispatched(WorkItemStatusChanged::class);
    }

    public function test_a_draft_cannot_go_anywhere_but_open(): void
    {
        $user = $this->signIn('projectManager');
        $draft = $this->draft($user);

        $this->from(route('tickets.show', $draft))->patch(route('tickets.status', $draft), ['status' => 'in_progress'])->assertSessionHas('error');
        $this->assertSame(TicketStatus::Draft, $draft->fresh()->status);
    }

    public function test_a_draft_cannot_be_resolved(): void
    {
        $user = $this->makeUser('projectManager');
        $draft = $this->draft($user);

        $this->expectException(InvalidStatusTransitionException::class);
        app(TicketService::class)->resolve($draft, ResolutionResult::Fixed, 'Token was refreshed and verified.', $user);
    }

    // ---------------------------------------------------------------- archive

    public function test_archiving_a_resolved_ticket_keeps_its_resolution_and_is_not_a_reopen(): void
    {
        $user = $this->signIn('projectManager');
        $ticket = Ticket::factory()->resolved()->create(['title' => 'Old resolved ticket', 'team_id' => $user->team_id]);

        $this->patch(route('tickets.status', $ticket), ['status' => 'archived'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Archived, $ticket->status);
        $this->assertSame(ResolutionResult::Fixed, $ticket->resolution_result);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'from_status' => 'resolved', 'to_status' => 'archived', 'to_workflow_owner' => null, 'actor_id' => $user->id, 'action' => 'status_changed']);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivityAction::StatusChanged->value]);
        $this->assertDatabaseMissing('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivityAction::Reopened->value]);
    }

    public function test_archived_tickets_leave_the_default_list_and_show_under_the_archived_filter(): void
    {
        $this->signIn('projectManager');
        $this->archived(['title' => 'Old archived ticket']);

        $this->get(route('tickets.index'))->assertOk()->assertDontSee('Old archived ticket');
        $this->get(route('tickets.index', ['status' => 'archived']))->assertOk()->assertSee('Old archived ticket');
    }

    public function test_restoring_an_archived_ticket_opens_it_again_without_the_old_resolution(): void
    {
        $pm = $this->signIn('projectManager');
        $ticket = $this->archived(['team_id' => $pm->team_id]);
        $operations = Team::factory()->operations()->create();

        // Restoring opens the ticket, and Open is held by an operations team, so the move names the team that receives
        // it (workflow.team_kind_required).
        $this->patch(route('tickets.status', $ticket), ['status' => 'open', 'handoff_team_id' => $operations->id])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->resolution_result);
        $this->assertNull($ticket->resolved_at);
        $this->assertSame(1, Ticket::query()->open()->count());
    }

    public function test_only_a_resolved_ticket_can_be_archived_and_an_archived_one_only_restored_to_open(): void
    {
        $pm = $this->signIn('projectManager');
        $open = Ticket::factory()->create(['team_id' => $pm->team_id]);
        $archived = $this->archived(['team_id' => $pm->team_id]);

        $this->from(route('tickets.show', $open))->patch(route('tickets.status', $open), ['status' => 'archived'])->assertSessionHas('error');
        $this->from(route('tickets.show', $archived))->patch(route('tickets.status', $archived), ['status' => 'reopened'])->assertSessionHas('error');

        $this->assertSame(TicketStatus::Open, $open->fresh()->status);
        $this->assertSame(TicketStatus::Archived, $archived->fresh()->status);
    }

    public function test_an_archived_ticket_cannot_be_resolved_again(): void
    {
        $user = $this->makeUser('projectManager');

        $this->expectException(InvalidStatusTransitionException::class);
        app(TicketService::class)->resolve($this->archived(), ResolutionResult::Fixed, 'Token was refreshed and verified.', $user);
    }

    // ------------------------------------------------------------ policy + cards

    public function test_the_policy_follows_the_status(): void
    {
        $team = Team::factory()->create(); // one team: what keeps the stranger out of the draft is the draft rule, not the scope
        $member = $this->makeUser(null, $team);
        $stranger = $this->makeUser(null, $team);
        $draft = $this->draft($member, ['team_id' => $team->id]);
        $resolved = Ticket::factory()->resolved()->create(['created_by' => $member->id, 'team_id' => $team->id]);
        $archived = $this->archived(['created_by' => $member->id, 'team_id' => $team->id]);

        $manager = $this->makeUser('projectManager', $team);

        $this->assertTrue($member->can('publish', $draft));
        $this->assertFalse($member->can('publish', $resolved));
        $this->assertFalse($member->can('share', $draft), 'a draft has no client page');
        $this->assertFalse($member->can('resolve', $draft));
        $this->assertFalse($member->can('resolve', $archived));
        // Phase 2: resolving, archiving and restoring follow the holding team's manager, not every member of the team.
        $this->assertFalse($member->can('resolve', $resolved));
        $this->assertTrue($manager->can('resolve', $resolved));
        $this->assertFalse($member->can('archive', $resolved));
        $this->assertTrue($manager->can('archive', $resolved));
        $this->assertFalse($member->can('archive', $draft));
        $this->assertFalse($member->can('unarchive', $archived));
        $this->assertTrue($manager->can('unarchive', $archived));
        $this->assertFalse($member->can('unarchive', $resolved));

        $this->assertFalse($stranger->can('view', $draft));
        $this->assertFalse($stranger->can('comment', $draft));
        $this->assertFalse($stranger->can('update', $draft));
        $this->assertTrue($stranger->can('view', $resolved));
    }

    public function test_the_cards_count_my_drafts_and_every_archived_ticket(): void
    {
        $me = $this->signIn();
        $this->draft($me);
        $this->draft($me);
        $this->draft($this->makeUser());
        $this->archived();
        $this->archived();
        $this->archived();
        Ticket::factory()->create();

        $this->assertSame(['draft' => 2, 'archived' => 3], app(TicketStatusCardsService::class)->forUser($me));

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('data-card="draft"', false)->assertSee('data-card="archived"', false);
    }
}
