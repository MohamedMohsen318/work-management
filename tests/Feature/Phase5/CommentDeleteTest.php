<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\AttachmentService;
use App\Services\Operations\Work\TaskCommentService;
use App\Services\Tech\Tickets\TicketCommentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Deleting a comment is a soft delete that records who deleted it. The staff timeline keeps a line
 * saying the comment was deleted, with no body; the files go out of the bin with it but stay on the disk, because a
 * soft delete can be undone.
 */
class CommentDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_row_survives_with_deleted_by_and_the_comment_leaves_the_thread(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'short lived']);

        $this->delete(route('comments.destroy', $comment))->assertSessionHasNoErrors();

        $this->assertSame(0, $ticket->internalComments()->count());
        $row = TicketComment::withTrashed()->findOrFail($comment->id);
        $this->assertNotNull($row->deleted_at);
        $this->assertSame($author->id, $row->deleted_by);
    }

    public function test_the_timeline_keeps_a_deleted_line_without_the_body(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'words that go away']);

        app(TicketCommentService::class)->delete($comment, $author);

        $entries = $ticket->timeline(10);
        $deleted = $entries->first(fn ($entry): bool => str_contains($entry->text, 'deleted a comment'));

        $this->assertNotNull($deleted, 'the timeline kept no deleted line');
        $this->assertStringNotContainsString('words that go away', $deleted->text);
    }

    public function test_the_page_shows_the_deleted_line_and_not_the_words(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'gone words here']);

        app(TicketCommentService::class)->delete($comment, $author);

        $response = $this->get(route('tickets.show', $ticket))->assertOk();

        $response->assertSeeText(__('ui.tickets.comment_deleted'));
        $response->assertDontSeeText('gone words here');
    }

    public function test_deleting_a_comment_soft_deletes_its_files_in_the_same_transaction(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = app(TicketCommentService::class)->add($ticket, 'with a file', $author, files: [
            UploadedFile::fake()->create('a.pdf', 4, 'application/pdf'),
        ]);

        $attachment = $comment->attachments()->firstOrFail();

        app(TicketCommentService::class)->delete($comment, $author);

        $this->assertNotNull(Attachment::withTrashed()->find($attachment->id)?->deleted_at);
        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_only_the_author_the_owner_or_the_holding_manager_may_delete(): void
    {
        $team = Team::factory()->operations()->create();
        $author = $this->makeUser('operationsMember', $team);
        $colleague = $this->makeUser('operationsMember', $team);
        $manager = $this->makeUser('operationsManager', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id]);

        $this->actingAs($colleague)->delete(route('comments.destroy', $comment))->assertForbidden();
        $this->assertNull($comment->fresh()?->deleted_at);

        $this->actingAs($manager)->delete(route('comments.destroy', $comment))->assertSessionHasNoErrors();
        $this->assertNotNull($comment->fresh()?->deleted_at);
    }

    public function test_a_task_comment_is_deleted_the_same_way(): void
    {
        $author = $this->signIn();
        $task = Task::factory()->create(['team_id' => $author->team_id]);
        $comment = TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $author->id]);

        app(TaskCommentService::class)->delete($comment, $author);

        $this->assertNotNull(TaskComment::withTrashed()->find($comment->id)?->deleted_at);
        $this->assertSame($author->id, TaskComment::withTrashed()->find($comment->id)?->deleted_by);
    }

    public function test_a_deleted_comment_cannot_be_edited_or_moved_afterwards(): void
    {
        $owner = $this->signIn('owner');
        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);
        $comment->delete();

        // The route binding does not find a trashed comment, so the id answers 404 like any unknown id.
        $this->actingAs($owner)->patch(route('comments.visibility', $comment), ['visibility' => 'customer'])->assertNotFound();
    }
}
