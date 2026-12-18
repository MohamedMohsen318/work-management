<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Enums\CommentVisibility;
use App\Services\Rules\CommentAttachmentRefusedException;
use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\AttachmentService;
use App\Services\Tech\Tickets\TicketCommentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A customer update holds no files: there is no token-scoped download route, so a file on the customer
 * thread would be a file the customer can read the name of and never open. The refusal happens at write time, names
 * the files, and flipping an internal comment that holds files is refused the same way. Internal to customer is the
 * only direction that can be refused; customer to internal always works and keeps the files.
 */
class CommentAttachmentInheritanceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): TicketCommentService
    {
        return app(TicketCommentService::class);
    }

    public function test_an_internal_comment_takes_files(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $comment = $this->service()->add($ticket, 'the log is attached', $author, files: [
            UploadedFile::fake()->create('log.pdf', 20, 'application/pdf'),
        ]);

        $this->assertSame(1, $comment->attachments()->count());
        $file = $comment->attachments()->firstOrFail();
        $this->assertSame($comment->id, $file->ticket_comment_id);
        $this->assertNull($file->ticket_id, 'a file on a comment names the comment, not the ticket');
    }

    public function test_a_customer_update_refuses_files_at_write_time(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        try {
            $this->service()->add($ticket, 'see the file', $author, CommentVisibility::Customer, [
                UploadedFile::fake()->create('private.pdf', 10, 'application/pdf'),
            ]);
            $this->fail('A customer update took a file.');
        } catch (CommentAttachmentRefusedException $e) {
            $this->assertStringContainsString('private.pdf', $e->getMessage());
        }

        $this->assertSame(0, TicketComment::query()->count());
        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_flipping_a_comment_that_holds_files_is_refused_and_names_them(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = $this->service()->add($ticket, 'logs', $author, files: [
            UploadedFile::fake()->create('first.pdf', 5, 'application/pdf'),
            UploadedFile::fake()->create('second.pdf', 5, 'application/pdf'),
        ]);

        try {
            $this->service()->changeVisibility($comment, CommentVisibility::Customer, $author);
            $this->fail('The comment moved to the customer thread with its files.');
        } catch (CommentAttachmentRefusedException $e) {
            $this->assertStringContainsString('first.pdf', $e->getMessage());
            $this->assertStringContainsString('second.pdf', $e->getMessage());
        }

        $this->assertSame(CommentVisibility::Internal, $comment->fresh()?->visibility);
        $this->assertSame(2, $comment->attachments()->count());
    }

    public function test_customer_to_internal_always_works_and_keeps_the_files(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = $this->service()->add($ticket, 'update', $author, CommentVisibility::Customer);

        $this->service()->changeVisibility($comment, CommentVisibility::Internal, $author);

        $this->assertSame(CommentVisibility::Internal, $comment->fresh()?->visibility);

        // And now it may take a file.
        app(AttachmentService::class)->storeMany(
            [UploadedFile::fake()->create('now-allowed.pdf', 5, 'application/pdf')],
            $comment,
            $author,
        );

        $this->assertSame(1, $comment->attachments()->count());
    }

    public function test_deleting_a_comment_soft_deletes_its_files_and_keeps_the_bytes(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = $this->service()->add($ticket, 'logs', $author, files: [
            UploadedFile::fake()->create('keep.pdf', 5, 'application/pdf'),
        ]);

        $attachment = $comment->attachments()->firstOrFail();
        $path = $attachment->path;

        $this->service()->delete($comment, $author);

        $this->assertSame(0, $comment->attachments()->count(), 'a soft-deleted file leaves the live query');
        $this->assertNotNull(Attachment::withTrashed()->find($attachment->id)?->deleted_at);
        Storage::disk(AttachmentService::DISK)->assertExists($path);
    }

    public function test_a_force_delete_takes_the_bytes_with_it(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);
        $comment = $this->service()->add($ticket, 'logs', $author, files: [
            UploadedFile::fake()->create('gone.pdf', 5, 'application/pdf'),
        ]);

        $attachment = $comment->attachments()->firstOrFail();
        $path = $attachment->path;

        app(AttachmentService::class)->delete($attachment, $author);

        Storage::disk(AttachmentService::DISK)->assertMissing($path);
        $this->assertSame(0, Attachment::withTrashed()->whereKey($attachment->id)->count());
    }
}
