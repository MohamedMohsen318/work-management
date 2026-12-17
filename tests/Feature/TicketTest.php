<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Enums\ResolutionResult;
use App\Enums\TicketActivityAction;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Events\UserAssigned;
use App\Models\Attachment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(User $assignee, array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Orders not syncing',
            'description' => 'Orders from the partner are missing.',
            'team_id' => auth()->user()?->team_id ?? Team::factory()->create()->id, // a member works in their own team
            'category' => TicketCategory::Bug->value,
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            'needs_tech' => '1',
            'assignee_ids' => [$assignee->id],
            'links' => ['https://docs.example.test/runbook', ''],
        ];
    }

    public function test_ticket_is_created_with_assignees_links_attachments_history_and_audit_trail(): void
    {
        Storage::fake(AttachmentService::DISK);
        $actor = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $actor->team);

        $response = $this->post(route('tickets.store'), $this->payload($assignee) + [
            'attachments' => [UploadedFile::fake()->create('log.txt', 20), UploadedFile::fake()->create('shot.png', 100)],
        ]);

        $ticket = Ticket::query()->firstOrFail();
        $response->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame('TKT-'.(1000 + $ticket->id), $ticket->reference);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertTrue($ticket->needs_tech);
        $this->assertEqualsCanonicalizing([$assignee->id], $ticket->assignees->pluck('id')->all());
        $this->assertTrue($ticket->followers->contains($actor), 'the creator follows the ticket automatically');
        $this->assertCount(1, $ticket->links, 'blank links are ignored');
        $this->assertCount(2, $ticket->attachments);
        $this->assertCount(1, $ticket->activities()->whereNotNull('to_status')->get());

        foreach ($ticket->attachments as $file) {
            Storage::disk(AttachmentService::DISK)->assertExists($file->path);
        }

        $events = TicketActivity::query()->where('ticket_id', $ticket->id)->pluck('action')->map->value->all();
        $this->assertContains(TicketActivityAction::Created->value, $events);
        $this->assertContains(TicketActivityAction::AssigneesChanged->value, $events);
        $this->assertContains(TicketActivityAction::AttachmentAdded->value, $events);
        $this->assertContains(TicketActivityAction::LinkAdded->value, $events);
    }

    public function test_assigning_a_ticket_notifies_the_assignee_but_not_the_actor(): void
    {
        $actor = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $actor->team);

        $this->post(route('tickets.store'), $this->payload($assignee, ['assignee_ids' => [$assignee->id, $actor->id]]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('user_notifications', ['user_id' => $assignee->id, 'type' => NotificationType::Assigned->value]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $actor->id]);
    }

    public function test_assignment_event_is_dispatched_once_per_new_assignee(): void
    {
        Event::fake([UserAssigned::class]);
        $actor = $this->signInIntake();
        $a = $this->makeUser('operationsMember', $actor->team);
        $b = $this->makeUser('operationsMember', $actor->team);

        $this->post(route('tickets.store'), $this->payload($a, ['assignee_ids' => [$a->id, $b->id]]));

        Event::assertDispatchedTimes(UserAssigned::class, 2);
    }

    public function test_validation_errors_are_translated_to_arabic(): void
    {
        $this->signInIntake()->update(['locale' => 'ar']);

        $this->post(route('tickets.store'), [])->assertSessionHasErrors([
            'title' => 'الرجاء كتابة عنوان للتذكرة.',
            'assignee_ids' => 'أسند التذكرة إلى شخص واحد على الأقل.',
            'due_date' => 'حدد تاريخ الاستحقاق.',
        ]);
    }

    public function test_past_due_dates_and_bad_links_are_rejected(): void
    {
        $actor = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $actor->team);

        $this->post(route('tickets.store'), $this->payload($assignee, ['due_date' => now()->subDay()->toDateString(), 'links' => ['not-a-url']]))
            ->assertSessionHasErrors(['due_date', 'links.0']);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_dangerous_file_types_are_rejected(): void
    {
        Storage::fake(AttachmentService::DISK);
        $actor = $this->signInIntake();

        $this->post(route('tickets.store'), $this->payload($this->makeUser('operationsMember', $actor->team)) + ['attachments' => [UploadedFile::fake()->create('shell.php', 1)]])
            ->assertSessionHasErrors('attachments.0');
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_a_member_of_another_team_cannot_reach_a_ticket_outside_their_scope(): void
    {
        // Phase 2 removed the read-only client role, and with it the "follow it and read it" window this test used
        // to describe. A person outside the ticket's scope now gets a 404 from route binding, and the read-only view
        // of a ticket is the public share link (TicketShareTest, the token page), not an account.
        $outsider = $this->makeUser(null, Team::factory()->create()); // a technical member of another technical team
        $this->actingAs($outsider);
        // the factory puts a ticket in the signed-in person's team unless it is told otherwise
        $ticket = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);

        $this->get(route('tickets.index'))->assertOk();
        $this->get(route('tickets.show', $ticket))->assertNotFound();
        $this->get(route('tickets.create'))->assertForbidden(); // and intake is not theirs either
        $this->post(route('tickets.comments.store', $ticket), ['body' => 'hi'])->assertNotFound();
        $this->patch(route('tickets.status', $ticket), ['status' => 'in_progress'])->assertNotFound();
    }

    public function test_status_follows_the_state_machine_and_records_history(): void
    {
        // Phase 2 puts the queue between the two teams in the table: a ticket opens into waiting_for_technical and the
        // technical manager picks it up from there (TicketStatus::transitionsFor, TransitionMatrixTest).
        $user = $this->signIn('projectManager');
        $ticket = Ticket::factory()->status(TicketStatus::WaitingForTechnical)->create();

        $this->patch(route('tickets.status', $ticket), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'to_status' => 'in_progress', 'to_workflow_owner' => 'tech', 'actor_id' => $user->id, 'action' => 'status_changed']);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivityAction::StatusChanged->value]);
    }

    public function test_invalid_transitions_are_refused_with_a_flash_error_and_nothing_changes(): void
    {
        $this->signIn('projectManager');
        $ticket = Ticket::factory()->status(TicketStatus::Resolved)->create();

        $this->from(route('tickets.show', $ticket))->patch(route('tickets.status', $ticket), ['status' => 'in_progress'])
            ->assertRedirect(route('tickets.show', $ticket))->assertSessionHas('error');

        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
        $this->assertSame(0, TicketActivity::query()->whereNotNull('to_status')->count());
    }

    public function test_resolving_requires_the_resolve_action_with_result_and_summary(): void
    {
        $this->signIn('projectManager');
        $ticket = Ticket::factory()->status(TicketStatus::InProgress)->create();

        $this->patch(route('tickets.status', $ticket), ['status' => 'resolved'])->assertSessionHas('error');
        $this->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'short'])->assertSessionHasErrors('summary');

        $this->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'Token was refreshed and verified.'])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Resolved, $ticket->status);
        $this->assertSame(ResolutionResult::Fixed, $ticket->resolution_result);
        $this->assertNotNull($ticket->resolved_at);
    }

    public function test_reopening_clears_the_resolution(): void
    {
        $this->signIn('projectManager');
        $ticket = Ticket::factory()->resolved()->create();

        // a move back carries the reason the team needs, so the form sends one (workflow.note_required)
        $this->patch(route('tickets.status', $ticket), ['status' => 'reopened', 'note' => 'The customer says it came back.'])
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::Reopened, $ticket->status);
        $this->assertNull($ticket->resolution_result);
        $this->assertNull($ticket->resolved_at);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivityAction::Reopened->value]);
    }

    public function test_priority_change_is_audited_and_notifies_the_assignees(): void
    {
        $actor = $this->signIn('projectManager');
        $assignee = $this->makeUser();
        $ticket = Ticket::factory()->create(['priority' => 'low']);
        $ticket->assignees()->attach($assignee);

        $this->put(route('tickets.update', $ticket), ['priority' => 'critical'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => TicketActivityAction::PriorityChanged->value, 'actor_id' => $actor->id]);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $assignee->id, 'type' => NotificationType::PriorityChanged->value]);
    }

    public function test_a_team_member_cannot_edit_a_ticket_they_are_not_involved_in(): void
    {
        $this->signIn();
        $ticket = Ticket::factory()->create();

        $this->put(route('tickets.update', $ticket), ['title' => 'Hacked'])->assertForbidden();
        $this->delete(route('tickets.destroy', $ticket))->assertForbidden();
    }

    public function test_comment_mentions_notify_the_mentioned_user(): void
    {
        $author = $this->signIn();
        $mentioned = $this->makeUser(attributes: ['username' => 'sara.khalid', 'team_id' => $author->team_id]);
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => 'Can you check this @sara.khalid? Thanks @ghost.user'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('ticket_comments', 1);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $mentioned->id, 'type' => NotificationType::Mentioned->value]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $author->id]);
        // A comment writes no activity row any more (paper 2.6.1); the mention lives in the notification.
        $this->assertDatabaseMissing('ticket_activities', ['action' => 'comment_added']);
    }

    public function test_follow_and_unfollow(): void
    {
        $user = $this->signIn(); // a client cannot follow by themselves (T-04): see TicketVisibilityTest
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.follow', $ticket))->assertSessionHasNoErrors();
        $this->assertTrue($ticket->followers()->whereKey($user->id)->exists());

        $this->delete(route('tickets.unfollow', $ticket));
        $this->assertFalse($ticket->followers()->whereKey($user->id)->exists());
    }

    public function test_attachments_are_private_and_only_downloadable_when_authorised(): void
    {
        Storage::fake(AttachmentService::DISK);
        $this->signIn('projectManager');
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('spec.pdf', 12)]])->assertSessionHasNoErrors();
        $attachment = $ticket->attachments()->firstOrFail();

        $this->get(route('attachments.download', $attachment))->assertOk()->assertDownload('spec.pdf');

        auth()->logout();
        $this->get(route('attachments.download', $attachment))->assertRedirect(route('login'));
    }

    public function test_deleting_an_attachment_removes_the_physical_file(): void
    {
        Storage::fake(AttachmentService::DISK);
        $this->signIn('projectManager');
        $ticket = Ticket::factory()->create();
        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('a.pdf', 5)]]);
        $attachment = $ticket->attachments()->firstOrFail();

        $this->delete(route('attachments.destroy', $attachment))->assertSessionHasNoErrors();

        Storage::disk(AttachmentService::DISK)->assertMissing($attachment->path);
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_a_failed_creation_leaves_no_orphan_rows_or_files(): void
    {
        Storage::fake(AttachmentService::DISK);
        $actor = $this->signIn();

        // The second file fails after the first one is already on disk.
        $saved = 0;
        Attachment::creating(function () use (&$saved): void {
            if (++$saved === 2) {
                throw new \RuntimeException('disk full');
            }
        });

        try {
            app(TicketService::class)->create([
                'title' => 'x', 'description' => 'y', 'team_id' => $actor->team_id, 'category' => TicketCategory::Bug->value,
                'priority' => 'low', 'assignee_ids' => [],
            ], $actor, [UploadedFile::fake()->create('first.txt', 1), UploadedFile::fake()->create('second.txt', 1)]);
            $this->fail('Expected the second attachment to fail');
        } catch (\RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk(AttachmentService::DISK)->allFiles());
    }

    public function test_the_created_activity_row_stores_the_real_reference(): void
    {
        $actor = $this->signIn();
        $ticket = app(TicketService::class)->create([
            'title' => 'Real reference', 'description' => 'y', 'team_id' => $actor->team_id,
            'category' => TicketCategory::Bug->value, 'priority' => 'low',
        ], $actor);

        $row = $ticket->activities()->where('action', 'created')->firstOrFail();
        $this->assertSame('TKT-'.(1000 + $ticket->id), $ticket->reference);
        $this->assertSame($ticket->reference, $row->meta['reference']);
    }

    public function test_removing_a_follower_is_logged_as_a_removal(): void
    {
        $actor = $this->signIn();
        $mate = $this->makeUser(null, $actor->team);
        $ticket = app(TicketService::class)->create([
            'title' => 'Followers', 'description' => 'y', 'team_id' => $actor->team_id,
            'category' => TicketCategory::Bug->value, 'priority' => 'low', 'follower_ids' => [$mate->id],
        ], $actor);

        app(TicketService::class)->update($ticket, ['follower_ids' => []], $actor);

        $row = $ticket->activities()->where('action', 'follower_removed')->firstOrFail();
        $this->assertSame([$mate->name], $row->meta['removed']);
        $this->assertSame(0, $ticket->activities()->where('action', 'follower_added')->count());
    }

    public function test_ticket_page_shows_the_time_spent_with_each_party(): void
    {
        $this->signIn();
        $ticket = Ticket::factory()->resolved()->create(['resolved_at' => now()]);
        $base = now()->subHours(40)->subMinutes(15);
        foreach ([[null, 'open', 'operations', 0], ['open', 'in_progress', 'tech', 2], ['in_progress', 'waiting_for_customer_response', 'customer', 6], ['waiting_for_customer_response', 'waiting_for_operations', 'operations', 18.25], ['waiting_for_operations', 'resolved', null, 40.25]] as [$from, $to, $owner, $hours]) {
            $ticket->activities()->create(['action' => 'status_changed', 'from_status' => $from, 'to_status' => $to, 'to_workflow_owner' => $owner, 'created_at' => $base->copy()->addMinutes((int) ($hours * 60))]);
        }
        $ticket->forceFill(['resolved_at' => $base->copy()->addHours(40)->addMinutes(15)])->save();

        $this->get(route('tickets.show', $ticket))->assertOk()->assertSeeText('4 hours')->assertSeeText('1 day')->assertSeeText('12 hours 15 minutes');
    }

    public function test_listing_supports_filters(): void
    {
        $this->signIn();
        Ticket::factory()->create(['title' => 'Payment gateway down', 'priority' => 'critical']);
        Ticket::factory()->create(['title' => 'Typo on login page', 'priority' => 'low']);

        $this->get(route('tickets.index', ['q' => 'gateway']))->assertOk()->assertSeeText('Payment gateway down')->assertDontSeeText('Typo on login page');
        $this->get(route('tickets.index', ['priority' => 'low']))->assertSeeText('Typo on login page')->assertDontSeeText('Payment gateway down');
        $this->get(route('tickets.index', ['priority' => 'bogus']))->assertSessionHasErrors('priority');
    }
}
