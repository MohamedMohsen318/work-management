<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Enums\CommentVisibility;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A ticket has two comment threads (paper 2.7.1): internal notes that staff see, and customer updates stored for the
 * client thread and shown to staff separately. Internal comments never appear in the customer thread, and neither
 * appears on the public share page.
 */
class TicketCommentVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_comment_is_internal_unless_the_person_says_otherwise(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => 'A note for the team'])->assertSessionHasNoErrors();

        $comment = TicketComment::query()->where('body', 'A note for the team')->firstOrFail();

        $this->assertSame(CommentVisibility::Internal, $comment->visibility);
        $this->assertSame($author->id, $comment->author_id);
    }

    public function test_a_customer_update_is_stored_with_its_own_visibility(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), [
            'body' => 'We are on it, you will hear from us today.',
            'visibility' => 'customer',
        ])->assertSessionHasNoErrors();

        $comment = TicketComment::query()->firstOrFail();

        $this->assertSame(CommentVisibility::Customer, $comment->visibility);
        $this->assertTrue($comment->isCustomerVisible());
    }

    public function test_the_page_renders_the_two_threads_separately(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'Internal words here']);
        TicketComment::factory()->customer()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'Customer words here']);

        $response = $this->get(route('tickets.show', $ticket))->assertOk();

        $response->assertSeeText('Internal words here');
        $response->assertSeeText('Customer words here');
        $response->assertSeeText(__('ui.tickets.comments_internal'));
        $response->assertSeeText(__('ui.tickets.comments_customer'));
    }

    public function test_an_internal_comment_is_not_in_the_customer_thread(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'Internal only']);
        TicketComment::factory()->customer()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'For the customer']);

        $this->assertSame(['For the customer'], $ticket->customerComments()->pluck('body')->all());
        $this->assertSame(['Internal only'], $ticket->internalComments()->pluck('body')->all());
    }

    /**
     * Phase 5 must prove the public surface did not grow: the allowlist is the ticket's own fields, and a comment is
     * not one of them, in either thread.
     */
    public function test_neither_thread_appears_on_the_public_share_page(): void
    {
        $author = $this->makeUser('operationsMember');
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $link = app(TicketShareService::class)->share($ticket, now()->addDay(), 'en', $author);

        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'Internal secret words']);
        TicketComment::factory()->customer()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'Customer thread words']);

        $html = (string) $this->get(route('public-ticket', ['token' => $link->token]))->assertOk()->getContent();

        $this->assertStringNotContainsString('Internal secret words', $html);
        $this->assertStringNotContainsString('Customer thread words', $html);
    }

    public function test_a_comment_needs_a_body(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, TicketComment::query()->count());
    }

    public function test_an_outsider_cannot_comment_and_learns_nothing(): void
    {
        $outsider = $this->makeUser(null, Team::factory()->create());
        $ticket = Ticket::factory()->create();

        $this->actingAs($outsider)
            ->post(route('tickets.comments.store', $ticket), ['body' => 'Let me in'])
            ->assertNotFound();

        $this->assertSame(0, TicketComment::query()->count());
    }

    public function test_the_author_of_a_deleted_account_keeps_the_comment(): void
    {
        $author = User::factory()->create();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id]);

        $author->forceDelete();

        $this->assertNull($comment->fresh()?->author_id);
        $this->assertDatabaseHas('ticket_comments', ['id' => $comment->id]);
    }
}
