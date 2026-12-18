<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\CommentVisibility;
use App\Enums\TicketActivityAction;
use App\Events\UserMentioned;
use App\Models\Attachment;
use App\Models\CommentMention;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\AttachmentService;
use App\Services\Comments\MentionParser;
use App\Services\Rules\CommentAttachmentRefusedException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TicketCommentService
{
    public function __construct(
        private readonly AttachmentService $attachments,
        private readonly MentionParser $mentions,
        private readonly ActivityRecorder $activity,
    ) {}

    /** @param  iterable<UploadedFile>  $files */
    public function add(
        Ticket $ticket,
        string $body,
        User $actor,
        CommentVisibility $visibility = CommentVisibility::Internal,
        iterable $files = [],
    ): TicketComment {
        $files = is_array($files) ? $files : iterator_to_array($files, false);

        if ($files !== [] && ! $visibility->allowsAttachments()) {
            throw CommentAttachmentRefusedException::customerVisible($this->names($files));
        }

        return DB::transaction(function () use ($ticket, $body, $actor, $visibility, $files): TicketComment {
            /** @var TicketComment $comment */
            $comment = $ticket->comments()->create([
                'author_id' => $actor->getKey(),
                'body' => $body,
                'visibility' => $visibility,
            ]);

            if ($files !== []) {
                $this->attachments->storeMany($files, $comment, $actor);
            }

            $this->syncMentions($comment, $body, $actor);

            return $comment->fresh(['author', 'attachments', 'mentions']) ?? $comment;
        });
    }

    public function edit(TicketComment $comment, string $body, User $actor): void
    {
        DB::transaction(function () use ($comment, $body, $actor): void {
            $comment->forceFill(['body' => $body, 'edited_at' => now()])->save();

            $this->syncMentions($comment, $body, $actor);
        });
    }

    public function changeVisibility(TicketComment $comment, CommentVisibility $to, User $actor): void
    {
        $from = $comment->visibility;

        if ($from === $to) {
            return;
        }

        if (! $to->allowsAttachments()) {
            $names = $comment->attachments()->pluck('original_name')->all();

            if ($names !== []) {
                throw CommentAttachmentRefusedException::holdsFiles($names);
            }
        }

        DB::transaction(function () use ($comment, $from, $to, $actor): void {
            $comment->forceFill(['visibility' => $to])->save();

            $this->activity->record($comment->ticket, TicketActivityAction::CommentVisibilityChanged, $actor, [
                'comment_id' => $comment->getKey(),
                'from' => $from->value,
                'to' => $to->value,
            ]);
        });
    }

    public function delete(TicketComment $comment, User $actor): void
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

    private function syncMentions(TicketComment $comment, string $body, User $actor): void
    {
        CommentMention::query()->where('ticket_comment_id', $comment->getKey())->delete();

        /** @var Collection<int, User> $users */
        $users = $this->mentions->users($body, $actor)
            ->filter(fn (User $user): bool => $comment->ticket->canBeSeenBy($user))
            ->values();

        foreach ($users as $user) {
            CommentMention::query()->create([
                'user_id' => $user->getKey(),
                'ticket_comment_id' => $comment->getKey(),
                'created_at' => now(),
            ]);
        }

        foreach ($users as $user) {
            UserMentioned::dispatch($comment, $user);
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<string>
     */
    private function names(array $files): array
    {
        return array_map(fn (UploadedFile $file): string => $file->getClientOriginalName(), $files);
    }
}
