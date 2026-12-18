<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Services\Rules\TaskAttachmentLimitException;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Services\AttachmentService;
use App\Services\Operations\Work\TaskCommentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Task comments: one thread, no visibility column, files allowed, mentions recorded, soft delete. A task
 * is internal work, so there is nothing to decide about who may read a comment beyond who may see the task.
 */
class TaskCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_task_comment_table_has_no_visibility_column(): void
    {
        $this->assertFalse(Schema::hasColumn('task_comments', 'visibility'));
        $this->assertTrue(Schema::hasColumn('ticket_comments', 'visibility'));
    }

    public function test_a_member_writes_a_comment_and_a_file(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $task = Task::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tasks.comments.store', $task), [
            'body' => 'the fix is in the branch',
            'files' => [UploadedFile::fake()->create('diff.pdf', 6, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $comment = TaskComment::query()->firstOrFail();

        $this->assertSame($task->id, $comment->task_id);
        $this->assertSame($author->id, $comment->author_id);
        $this->assertSame(1, $comment->attachments()->count());
    }

    public function test_the_task_page_renders_its_comments_and_the_author_can_delete(): void
    {
        $author = $this->signIn();
        $task = Task::factory()->create(['team_id' => $author->team_id]);
        $comment = TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $author->id, 'body' => 'on the page']);

        $this->get(route('tasks.show', $task))->assertOk()->assertSeeText('on the page');

        $this->delete(route('comments.destroy', $comment))->assertSessionHasNoErrors();

        $this->assertNotNull(TaskComment::withTrashed()->find($comment->id)?->deleted_at);
    }

    public function test_a_stranger_cannot_comment_on_the_task(): void
    {
        $stranger = $this->makeUser(null, Team::factory()->create());
        $task = Task::factory()->create(['team_id' => Team::factory()->create()->id]);

        $this->actingAs($stranger)->post(route('tasks.comments.store', $task), ['body' => 'hello'])->assertNotFound();

        $this->assertSame(0, TaskComment::query()->count());
    }

    public function test_editing_keeps_the_author_and_marks_the_time(): void
    {
        $author = $this->signIn();
        $task = Task::factory()->create(['team_id' => $author->team_id]);
        $comment = TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $author->id, 'body' => 'first words']);

        app(TaskCommentService::class)->edit($comment, 'second words', $author);

        $fresh = $comment->fresh();
        $this->assertSame('second words', $fresh?->body);
        $this->assertNotNull($fresh?->edited_at);
    }

    public function test_a_colleague_cannot_rewrite_somebody_elses_comment(): void
    {
        $team = Team::factory()->technical()->create();
        $author = $this->makeUser('technicalMember', $team);
        $colleague = $this->makeUser('technicalMember', $team);
        $task = Task::factory()->create(['team_id' => $team->id]);
        $comment = TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $author->id, 'body' => 'mine']);

        $this->actingAs($colleague)
            ->patch(route('comments.update', $comment), ['body' => 'not yours'])
            ->assertForbidden();

        $this->assertSame('mine', $comment->fresh()?->body);
    }

    public function test_the_files_of_a_task_and_its_comments_share_one_budget(): void
    {
        Storage::fake(AttachmentService::DISK);

        $author = $this->signIn();
        $task = Task::factory()->create(['team_id' => $author->team_id]);

        for ($i = 0; $i < 10; $i++) {
            $task->attachments()->forceCreate([
                'user_id' => $author->id, 'disk' => AttachmentService::DISK, 'path' => "task/{$i}.pdf",
                'original_name' => "{$i}.pdf", 'mime_type' => 'application/pdf', 'size' => 10,
            ]);
        }

        $comment = TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $author->id]);

        $this->expectException(TaskAttachmentLimitException::class);

        app(AttachmentService::class)->storeMany([UploadedFile::fake()->create('eleventh.pdf', 1, 'application/pdf')], $comment, $author);
    }
}
