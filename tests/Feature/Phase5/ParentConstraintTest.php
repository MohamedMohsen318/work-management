<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Models\CommentMention;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The two one-of-N tables (paper 2.7.2): comment_mentions names exactly one comment, and attachments names exactly one
 * parent out of four. The CHECK constraints are the rule, so this test asks the database rather than the models, and it
 * also proves the cascade deletes and the one column that must stay out of the CHECK (deleted_by, SET NULL, which
 * MySQL refuses to combine with a CHECK that reads it: error 3823).
 */
class ParentConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_mention_with_no_comment_is_refused(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('comment_mentions')->insert(['user_id' => $user->id, 'created_at' => now()]);
    }

    public function test_a_mention_with_two_comments_is_refused(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $task = Task::factory()->create();
        $ticketComment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);
        $taskComment = TaskComment::factory()->create(['task_id' => $task->id]);

        $this->expectException(QueryException::class);

        DB::table('comment_mentions')->insert([
            'user_id' => $user->id,
            'ticket_comment_id' => $ticketComment->id,
            'task_comment_id' => $taskComment->id,
            'created_at' => now(),
        ]);
    }

    public function test_an_attachment_with_no_parent_is_refused(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('attachments')->insert([
            'user_id' => $user->id, 'disk' => 'attachments', 'path' => 'x.pdf',
            'original_name' => 'x.pdf', 'size' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_an_attachment_with_two_parents_is_refused(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $task = Task::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('attachments')->insert([
            'ticket_id' => $ticket->id, 'task_id' => $task->id, 'user_id' => $user->id,
            'disk' => 'attachments', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'size' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_deleted_by_is_not_read_by_the_check_so_it_may_be_set_null(): void
    {
        $uploader = User::factory()->create();
        $deleter = User::factory()->create();
        $ticket = Ticket::factory()->create();

        $id = DB::table('attachments')->insertGetId([
            'ticket_id' => $ticket->id, 'user_id' => $uploader->id, 'deleted_by' => $deleter->id,
            'disk' => 'attachments', 'path' => 'y.pdf', 'original_name' => 'y.pdf', 'size' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $deleter->forceDelete();

        $this->assertNull(DB::table('attachments')->where('id', $id)->value('deleted_by'));
        $this->assertSame($ticket->id, (int) DB::table('attachments')->where('id', $id)->value('ticket_id'));
    }

    public function test_deleting_a_ticket_takes_its_comments_and_their_files(): void
    {
        Storage::fake(AttachmentService::DISK);

        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);

        $attachment = $comment->attachments()->forceCreate([
            'user_id' => $ticket->created_by, 'disk' => AttachmentService::DISK, 'path' => 'c.pdf',
            'original_name' => 'c.pdf', 'size' => 1,
        ]);

        DB::table('comment_mentions')->insert([
            'user_id' => User::factory()->create()->id, 'ticket_comment_id' => $comment->id, 'created_at' => now(),
        ]);

        // A raw delete, so no observer writes an activity row for a ticket that is already gone.
        DB::table('tickets')->where('id', $ticket->id)->delete();

        $this->assertSame(0, DB::table('ticket_comments')->count());
        $this->assertSame(0, DB::table('comment_mentions')->count());
        $this->assertSame(0, DB::table('attachments')->where('id', $attachment->id)->count());
    }

    public function test_deleting_a_comment_takes_its_mentions_and_files(): void
    {
        Storage::fake(AttachmentService::DISK);

        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);
        $attachment = $comment->attachments()->forceCreate([
            'user_id' => $ticket->created_by, 'disk' => AttachmentService::DISK, 'path' => 'd.pdf',
            'original_name' => 'd.pdf', 'size' => 1,
        ]);
        $mention = CommentMention::query()->create([
            'user_id' => User::factory()->create()->id, 'ticket_comment_id' => $comment->id,
        ]);

        $comment->forceDelete();

        $this->assertSame(0, DB::table('comment_mentions')->where('id', $mention->id)->count());
        $this->assertSame(0, DB::table('attachments')->where('id', $attachment->id)->count());
    }

    public function test_a_mention_of_the_same_person_twice_on_one_comment_is_refused(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);

        CommentMention::query()->create(['user_id' => $user->id, 'ticket_comment_id' => $comment->id]);

        $this->expectException(QueryException::class);

        CommentMention::query()->create(['user_id' => $user->id, 'ticket_comment_id' => $comment->id]);
    }

    public function test_the_old_comments_table_and_the_morph_columns_are_gone(): void
    {
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('comments'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('attachments', 'attachable_type'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('attachments', 'attachable_id'));
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('ticket_comments'));
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('task_comments'));
    }
}
