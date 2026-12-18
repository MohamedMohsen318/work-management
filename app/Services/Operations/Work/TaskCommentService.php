<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Events\UserMentioned;
use App\Models\Attachment;
use App\Models\CommentMention;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\Comments\MentionParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Task comments. A task is internal work, so there is no customer thread and no visibility rule: what is
 * left is writing, editing, the mention rows, the files, and a soft delete that keeps the record.
 */
class TaskCommentService
{
    public function __construct(
        private readonly AttachmentService $attachments,
        private readonly MentionParser $mentions,
    ) {}

    /** @param  iterable<UploadedFile>  $files */
    public function add(Task $task, string $body, User $actor, iterable $files = []): TaskComment
    {
        $files = is_array($files) ? $files : iterator_to_array($files, false);

        return DB::transaction(function () use ($task, $body, $actor, $files): TaskComment {
            /** @var TaskComment $comment */
            $comment = $task->comments()->create(['author_id' => $actor->getKey(), 'body' => $body]);

            if ($files !== []) {
                $this->attachments->storeMany($files, $comment, $actor);
            }

            $this->syncMentions($comment, $body, $actor);

            return $comment->fresh(['author', 'attachments', 'mentions']) ?? $comment;
        });
    }

    public function edit(TaskComment $comment, string $body, User $actor): void
    {
        DB::transaction(function () use ($comment, $body, $actor): void {
            $comment->forceFill(['body' => $body, 'edited_at' => now()])->save();

            $this->syncMentions($comment, $body, $actor);
        });
    }

    public function delete(TaskComment $comment, User $actor): void
    {
        DB::transaction(function () use ($comment, $actor): void {
            $comment->forceFill(['deleted_by' => $actor->getKey()])->save();
            $comment->delete();

            $comment->attachments()->get()->each(function (Attachment $attachment) use ($actor): void {
                $attachment->forceFill(['deleted_by' => $actor->getKey()])->save();
                $attachment->delete();
            });
        });
    }

    private function syncMentions(TaskComment $comment, string $body, User $actor): void
    {
        CommentMention::query()->where('task_comment_id', $comment->getKey())->delete();

        /** @var Collection<int, User> $users */
        $users = $this->mentions->users($body, $actor)
            ->filter(fn (User $user): bool => $comment->task->canBeSeenBy($user))
            ->values();

        foreach ($users as $user) {
            CommentMention::query()->create([
                'user_id' => $user->getKey(),
                'task_comment_id' => $comment->getKey(),
                'created_at' => now(),
            ]);
        }

        foreach ($users as $user) {
            UserMentioned::dispatch($comment, $user);
        }
    }
}
