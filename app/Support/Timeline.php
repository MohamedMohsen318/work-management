<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\SprintActivity;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\UserEvent;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The timeline is a read-time merge of the activity rows and the comments (architecture paper 2.6.1): the reader sees
 * one stream, and the audit keeps both tables. The one dedupe rule is for history: a comment wrote an activity row
 * before this phase, so a comment_added row is suppressed whenever the comment it names still exists, which is exactly
 * when the comment itself is already in the stream.
 *
 * Phase 5 gives a ticket two threads in one table, and a deleted comment is a soft delete. Both show up here without a
 * second query: a customer update is the same line with the customer wording, and a trashed comment is a staff-only
 * "comment deleted" line with no body, because the words were deleted on purpose and the record of the act is not.
 */
final class Timeline
{
    public const ICONS = [
        'created' => 'plus-circle',
        'status_changed' => 'arrow-left-right',
        'resolved' => 'check-circle',
        'completed' => 'check-circle',
        'sprint_completed' => 'check-circle',
        'reopened' => 'rotate-ccw',
        'comment_added' => 'message-circle',
        'comment_visibility_changed' => 'eye',
        'assignees_changed' => 'users',
        'follower_added' => 'users',
        'follower_removed' => 'users',
        'attachment_added' => 'file',
        'attachment_removed' => 'file',
        'link_added' => 'external-link',
        'link_removed' => 'external-link',
        'share_created' => 'external-link',
        'share_rotated' => 'external-link',
        'reminder_created' => 'bell',
        'priority_changed' => 'flag',
        'moved_to_sprint' => 'layers',
        'moved_to_backlog' => 'inbox',
        'role_changed' => 'shield',
        'cluster_linked' => 'layers',
        'cluster_unlinked' => 'layers',
        'closed_with_open_tasks' => 'alert-triangle',
    ];

    /** @return Collection<int, TimelineEntry> newest first */
    public function forTicket(Ticket $ticket, int $limit = 15): Collection
    {
        $activities = $ticket->activities()->with('actor')->limit($limit * 2)->get();
        $comments = $ticket->comments()->withTrashed()->with('author')->limit($limit * 2)->get();

        return $this->merge(
            $activities->map(fn (TicketActivity $row): TimelineEntry => $this->entry($row)),
            $comments,
            $limit,
            TicketComment::class,
        );
    }

    /** @return Collection<int, TimelineEntry> newest first */
    public function forTask(Task $task, int $limit = 15): Collection
    {
        $activities = $task->activities()->with('actor')->limit($limit * 2)->get();
        $comments = $task->comments()->withTrashed()->with('author')->limit($limit * 2)->get();

        return $this->merge(
            $activities->map(fn (TaskActivity $row): TimelineEntry => $this->entry($row)),
            $comments,
            $limit,
            TaskComment::class,
        );
    }

    /** @return Collection<int, TimelineEntry> newest first */
    public function forSprint(Sprint $sprint, int $limit = 8): Collection
    {
        return $sprint->activities()->with('actor')->limit($limit)->get()
            ->map(fn (SprintActivity $row): TimelineEntry => $this->entry($row))
            ->values();
    }

    /** One activity row as a line. */
    public function entry(Model $activity): TimelineEntry
    {
        $action = $this->actionOf($activity) ?? 'updated';
        $meta = $this->metaOf($activity);
        $subject = $activity instanceof TaskActivity ? 'task' : 'ticket';

        return new TimelineEntry(
            kind: 'activity',
            at: $activity->getAttribute('created_at'),
            icon: self::ICONS[$action] ?? 'pencil',
            text: $this->describe($action, $meta, $this->actorName($activity), $subject),
            actor: $this->actorName($activity),
            commentId: isset($meta['comment_id']) ? (int) $meta['comment_id'] : null,
            subject: match (true) {
                $activity instanceof TaskActivity => 'task:'.$activity->getAttribute('task_id'),
                $activity instanceof SprintActivity => 'sprint:'.$activity->getAttribute('sprint_id'),
                $activity instanceof UserEvent => 'user:'.$activity->getAttribute('user_id'),
                default => 'ticket:'.$activity->getAttribute('ticket_id'),
            },
        );
    }

    /**
     * The localized sentence for one action (the whole of the old ActivityPresenter, keyed by action name).
     *
     * @param  array<string, mixed>  $meta
     */
    public function describe(string $action, array $meta, ?string $actor, string $subject = 'ticket'): string
    {
        $statusEnum = $subject === 'task' ? TaskStatus::class : TicketStatus::class;

        $params = [
            'user' => $actor ?? __('activity.system'),
            'from' => self::label($statusEnum, $meta['from'] ?? null)
                ?? self::label(Priority::class, $meta['from'] ?? null)
                ?? ($meta['from'] ?? ''),
            'to' => self::label($statusEnum, $meta['to'] ?? null)
                ?? self::label(Priority::class, $meta['to'] ?? null)
                ?? ($meta['to'] ?? ''),
            'result' => isset($meta['result']) ? (ResolutionResult::tryFrom((string) $meta['result'])?->label() ?? $meta['result']) : '',
            'excerpt' => $meta['excerpt'] ?? '',
            'name' => $meta['name'] ?? $meta['item'] ?? $meta['url'] ?? $meta['title'] ?? '',
            'added' => implode(', ', array_map('strval', (array) ($meta['added'] ?? []))) ?: '—',
            'removed' => implode(', ', array_map('strval', (array) ($meta['removed'] ?? []))) ?: '—',
            'sprint' => $meta['to_sprint'] ?? $meta['from_sprint'] ?? '',
            'fields' => isset($meta['changes']) && is_array($meta['changes'])
                ? collect(array_keys($meta['changes']))->map(fn (string $f): string => __('requests.attributes.'.$f) !== 'requests.attributes.'.$f ? __('requests.attributes.'.$f) : Str::headline($f))->implode(', ')
                : '',
            'completed' => $meta['completed'] ?? 0,
            'unfinished' => $meta['unfinished'] ?? 0,
        ];

        return __('activity.'.$action, $params);
    }

    /**
     * @param  Collection<int, TimelineEntry>  $activities
     * @param  Collection<int, TicketComment>|Collection<int, TaskComment>  $comments
     * @param  class-string<TicketComment|TaskComment>  $commentClass
     * @return Collection<int, TimelineEntry>
     */
    private function merge(Collection $activities, Collection $comments, int $limit, string $commentClass): Collection
    {
        $live = $this->liveCommentIds($activities, $commentClass);

        // The rule itself: an activity line naming a comment that still exists is the comment's own line twice.
        $kept = $activities->reject(fn (TimelineEntry $entry): bool => $entry->commentId !== null && isset($live[$entry->commentId]));

        $commentEntries = $comments->map(function (TicketComment|TaskComment $comment): TimelineEntry {
            $actor = $comment->author?->name;

            if ($comment->trashed()) {
                return new TimelineEntry(
                    kind: 'comment',
                    at: $comment->deleted_at ?? $comment->created_at,
                    icon: 'trash-2',
                    text: __('activity.comment_deleted', ['user' => $actor ?? __('activity.system')]),
                    actor: $actor,
                    subject: $this->subjectOf($comment),
                );
            }

            $customer = $comment instanceof TicketComment && $comment->isCustomerVisible();

            return new TimelineEntry(
                kind: 'comment',
                at: $comment->created_at,
                icon: $customer ? 'eye' : 'message-circle',
                text: __($customer ? 'activity.customer_update' : 'activity.comment_added', [
                    'user' => $actor ?? __('activity.system'),
                    'excerpt' => Str::limit(trim(strip_tags((string) $comment->body)), 120),
                ]),
                actor: $actor,
                subject: $this->subjectOf($comment),
            );
        });

        return $kept->concat($commentEntries)
            ->sortByDesc(fn (TimelineEntry $entry): int => $entry->at->getTimestamp())
            ->take($limit)
            ->values();
    }

    private function subjectOf(TicketComment|TaskComment $comment): string
    {
        return $comment instanceof TaskComment
            ? 'task:'.$comment->task_id
            : 'ticket:'.$comment->ticket_id;
    }

    /**
     * The comment ids the given lines name that still exist, deleted ones included: a deleted comment is still on the
     * stream as its own line, so a historical comment_added row would be the same act twice.
     *
     * @param  Collection<int, TimelineEntry>  $activities
     * @param  class-string<TicketComment|TaskComment>  $commentClass
     * @return array<int, true>
     */
    private function liveCommentIds(Collection $activities, string $commentClass): array
    {
        $ids = $activities->pluck('commentId')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $live = [];

        foreach ($commentClass::query()->withTrashed()->whereKey($ids)->pluck('id')->all() as $id) {
            $live[(int) $id] = true;
        }

        return $live;
    }

    /** @param class-string<BackedEnum> $enum */
    private static function label(string $enum, mixed $value): ?string
    {
        $case = is_string($value) ? $enum::tryFrom($value) : null;

        return $case !== null && method_exists($case, 'label') ? $case->label() : null;
    }

    private function actionOf(mixed $row): ?string
    {
        if (! $row instanceof Model) {
            return null;
        }

        $action = $row->getAttribute('action');

        return $action instanceof BackedEnum ? (string) $action->value : (is_string($action) ? $action : null);
    }

    /** @return array<string, mixed> */
    private function metaOf(mixed $row): array
    {
        if (! $row instanceof Model) {
            return [];
        }

        $meta = $row->getAttribute('meta');

        return is_array($meta) ? $meta : [];
    }

    private function actorName(mixed $row): ?string
    {
        if (! $row instanceof Model) {
            return null;
        }

        $actor = $row->relationLoaded('actor') ? $row->getRelation('actor') : null;

        return $actor instanceof User ? $actor->name : null;
    }
}
