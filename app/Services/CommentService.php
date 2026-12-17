<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Events\UserMentioned;
use App\Models\Comment;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommentService
{
    public function __construct(private readonly ActivityLogService $activity) {}

    public function add(Ticket|Task $subject, string $body, User $actor): Comment
    {
        return DB::transaction(function () use ($subject, $body, $actor): Comment {
            $comment = $subject->comments()->create(['user_id' => $actor->getKey(), 'body' => $body]);
            $mentioned = $this->mentionedUsers($body, $actor, $subject);

            $this->activity->log($subject, ActivityEvent::CommentAdded, [
                'comment_id' => $comment->id,
                'excerpt' => Str::limit($body, 120),
                'mentions' => $mentioned->pluck('id')->all(),
            ], causer: $actor);

            foreach ($mentioned as $user) {
                UserMentioned::dispatch($comment, $user);
            }

            return $comment;
        });
    }

    public function delete(Comment $comment): void
    {
        $comment->delete();
    }

    /**
     * Users referenced as @username inside the comment (the author is never "mentioned").
     *
     * QA-01: a mention only reaches people who may see the item, otherwise the comment notification
     * would open an item outside their scope.
     *
     * @return Collection<int, User>
     */
    public function mentionedUsers(string $body, User $actor, Ticket|Task $subject): Collection
    {
        preg_match_all('/(?<![\w@])@([A-Za-z0-9][A-Za-z0-9._-]*)/', $body, $matches);

        $handles = collect($matches[1])->map(fn (string $h): string => strtolower(rtrim($h, '.-_')))->unique()->values();

        if ($handles->isEmpty()) {
            return new Collection;
        }

        return User::query()->active()
            ->whereIn('username', $handles->all())
            ->whereKeyNot($actor->getKey())
            ->get()
            ->filter(fn (User $user): bool => $subject->canBeSeenBy($user))
            ->values();
    }
}
