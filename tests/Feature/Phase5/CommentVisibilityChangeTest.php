<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Enums\CommentVisibility;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\TicketCommentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Moving a comment between the two ticket threads is a permission, not an edit (paper 2.7.1): the owner and the
 * operations manager of the team that holds the ticket may do it, the author alone may not. The move writes exactly
 * one activity row naming the actor and the two values, and never the body.
 */
class CommentVisibilityChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_moves_a_comment_and_one_row_records_it(): void
    {
        $owner = $this->signIn('owner');
        $author = $this->makeUser();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = TicketComment::factory()->create([
            'ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'the private words',
        ]);

        $this->actingAs($owner)
            ->patch(route('comments.visibility', $comment), ['visibility' => 'customer'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CommentVisibility::Customer, $comment->fresh()?->visibility);

        $rows = $ticket->activities()->where('action', 'comment_visibility_changed')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($owner->id, $rows->first()?->actor_id);
        $this->assertSame('internal', $rows->first()?->meta['from']);
        $this->assertSame('customer', $rows->first()?->meta['to']);
        $this->assertSame($comment->id, $rows->first()?->meta['comment_id']);
        $this->assertArrayNotHasKey('body', $rows->first()?->meta ?? []);
        $this->assertStringNotContainsString('private words', (string) json_encode($rows->first()?->meta));
    }

    public function test_the_author_alone_cannot_move_their_own_comment(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id]);

        $this->patch(route('comments.visibility', $comment), ['visibility' => 'customer'])->assertForbidden();

        $this->assertSame(CommentVisibility::Internal, $comment->fresh()?->visibility);
        $this->assertSame(0, $ticket->activities()->where('action', 'comment_visibility_changed')->count());
    }

    public function test_an_operations_manager_of_the_holding_team_may_move_it(): void
    {
        $team = Team::factory()->operations()->create();
        $manager = $this->makeUser('operationsManager', $team);
        $author = $this->makeUser('operationsMember', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id]);

        $this->actingAs($manager)
            ->patch(route('comments.visibility', $comment), ['visibility' => 'customer'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CommentVisibility::Customer, $comment->fresh()?->visibility);
    }

    public function test_a_technical_manager_cannot_move_it(): void
    {
        $team = Team::factory()->technical()->create();
        $manager = $this->makeUser('technicalManager', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $manager->id]);

        $this->actingAs($manager)
            ->patch(route('comments.visibility', $comment), ['visibility' => 'customer'])
            ->assertForbidden();
    }

    public function test_a_person_out_of_scope_gets_a_404(): void
    {
        $outsider = $this->makeUser(null, Team::factory()->create());
        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);

        $this->actingAs($outsider)
            ->patch(route('comments.visibility', $comment), ['visibility' => 'customer'])
            ->assertNotFound();
    }

    public function test_the_same_value_writes_nothing(): void
    {
        $owner = $this->signIn('owner');
        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);

        app(TicketCommentService::class)->changeVisibility($comment, CommentVisibility::Internal, $owner);

        $this->assertSame(0, $ticket->activities()->where('action', 'comment_visibility_changed')->count());
    }

    public function test_a_task_comment_has_no_visibility_route_at_all(): void
    {
        $author = $this->signIn();
        $task = Task::factory()->create(['team_id' => $author->team_id]);
        $comment = TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $author->id]);

        // The route takes a ticket comment; a task comment id answers 404 because the binding only finds ticket ones.
        $this->patch('/comments/'.$comment->id.'/visibility', ['visibility' => 'customer'])->assertNotFound();

        $this->assertSame(1, TaskComment::query()->count());
    }

    public function test_the_service_refuses_a_visibility_it_does_not_know(): void
    {
        $owner = $this->signIn('owner');
        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);

        $this->actingAs($owner)
            ->patch(route('comments.visibility', $comment), ['visibility' => 'everyone'])
            ->assertSessionHasErrors('visibility');

        $this->assertSame(CommentVisibility::Internal, $comment->fresh()?->visibility);
    }
}
