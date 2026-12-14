<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketStatus;
use App\Events\UserAssigned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * All ticket business rules live here; controllers only translate HTTP <-> these methods.
 * Every mutating method runs in one transaction and writes to the audit trail.
 */
class TicketService
{
    public function __construct(
        private readonly ActivityLogService $activity,
        private readonly AttachmentService $attachments,
        private readonly LinkService $links,
    ) {}

    /**
     * @param  array<string, mixed>  $data  title, description, team_id, category_id, priority, due_date, needs_tech, assignee_ids, follower_ids, links, context
     * @param  list<UploadedFile>  $files
     */
    public function create(array $data, User $actor, array $files = []): Ticket
    {
        $storedPaths = [];

        try {
            $ticket = DB::transaction(function () use ($data, $actor, $files, &$storedPaths): Ticket {
                $ticket = Ticket::query()->create([
                    'reference' => 'TMP-'.Str::random(12),
                    'title' => $data['title'],
                    'description' => RichText::sanitize($data['description']) ?? '',
                    'context' => $data['context'] ?? null,
                    'team_id' => $data['team_id'],
                    'category_id' => $data['category_id'],
                    'priority' => $data['priority'],
                    'status' => ! empty($data['draft']) ? TicketStatus::Draft : TicketStatus::Open,
                    'needs_tech' => (bool) ($data['needs_tech'] ?? false),
                    'customer' => $data['customer'] ?? null,
                    'due_date' => $data['due_date'] ?? null,
                    'created_by' => $actor->getKey(),
                ]);

                // The human readable reference is derived from the primary key (no race conditions).
                $ticket->forceFill(['reference' => 'TKT-'.(1000 + $ticket->id)])->saveQuietly();

                $this->recordHistory($ticket, null, $ticket->status, $actor);
                $this->syncAssignees($ticket, Arr::wrap($data['assignee_ids'] ?? []), $actor);
                $this->syncFollowers($ticket, array_merge(Arr::wrap($data['follower_ids'] ?? []), [$actor->getKey()]), $actor, log: false);
                $this->links->addMany($ticket, Arr::wrap($data['links'] ?? []), $actor);

                foreach ($this->attachments->storeMany($files, $ticket, $actor) as $attachment) {
                    $storedPaths[] = $attachment->path;
                }

                return $ticket;
            });
        } catch (Throwable $e) {
            $this->attachments->purgePaths($storedPaths); // rollback also removes the files already written
            Log::channel('domain')->error('Ticket creation failed', ['actor_id' => $actor->getKey(), 'error' => $e->getMessage()]);

            throw $e;
        }

        Log::channel('domain')->info('Ticket created', ['ticket' => $ticket->reference, 'actor_id' => $actor->getKey()]);

        return $ticket->refresh();
    }

    /** @param array<string, mixed> $data */
    public function update(Ticket $ticket, array $data, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $data, $actor): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $oldPriority = $locked->priority;

            if (array_key_exists('description', $data)) {
                $data['description'] = RichText::sanitize($data['description']) ?? '';
            }

            $locked->fill(Arr::only($data, ['title', 'description', 'team_id', 'category_id', 'priority', 'due_date', 'needs_tech', 'context', 'customer']))->save();
            if ($locked->priority !== $oldPriority) {
                $this->activity->log($locked, ActivityEvent::PriorityChanged, ['from' => $oldPriority->value, 'to' => $locked->priority->value], causer: $actor);
                WorkItemPriorityChanged::dispatch($locked, $oldPriority->value, $locked->priority->value, $actor);
            }

            if (array_key_exists('assignee_ids', $data)) {
                $this->syncAssignees($locked, Arr::wrap($data['assignee_ids']), $actor);
            }

            if (array_key_exists('follower_ids', $data)) {
                $this->syncFollowers($locked, array_merge(Arr::wrap($data['follower_ids']), [$locked->created_by]), $actor);
            }

            return $locked->refresh();
        });
    }

    public function changePriority(Ticket $ticket, Priority $priority, User $actor): Ticket
    {
        return $this->update($ticket, ['priority' => $priority->value], $actor);
    }

    public function changeStatus(Ticket $ticket, TicketStatus $to, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $to, $actor): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $from = $locked->status;

            if ($from === $to) {
                return $locked;
            }

            if ($to === TicketStatus::Resolved) {
                throw new InvalidStatusTransitionException($from, $to, __('exceptions.use_resolve'));
            }

            if (! $from->canTransitionTo($to)) {
                throw new InvalidStatusTransitionException($from, $to);
            }

            if ($from === TicketStatus::Draft) {
                $this->assertReadyToPublish($locked, $to);
            }

            $attributes = ['status' => $to];

            if (($from === TicketStatus::Resolved && $to !== TicketStatus::Archived) || $from === TicketStatus::Archived) { // re-opening (or restoring from the archive) wipes the resolution; archiving keeps it
                $attributes += ['resolution_result' => null, 'resolution_summary' => null, 'resolved_at' => null, 'resolved_by' => null];
            }

            $locked->update($attributes);

            $this->recordHistory($locked, $from, $to, $actor);
            $this->activity->log($locked, $from === TicketStatus::Resolved && $to !== TicketStatus::Archived ? ActivityEvent::Reopened : ActivityEvent::StatusChanged, [
                'from' => $from->value, 'to' => $to->value,
            ], causer: $actor);

            if ($from === TicketStatus::Draft) { // publishing is not a status change: the people on the ticket hear they were assigned
                $locked->assignees()->get()->each(fn (User $assignee) => UserAssigned::dispatch($locked, $assignee, $actor));
            } else {
                WorkItemStatusChanged::dispatch($locked, $from->value, $to->value, $actor);
            }

            return $locked;
        });
    }

    public function resolve(Ticket $ticket, ResolutionResult $result, string $summary, User $actor): Ticket
    {
        return DB::transaction(function () use ($ticket, $result, $summary, $actor): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $from = $locked->status;

            if ($from === TicketStatus::Resolved) {
                throw new InvalidStatusTransitionException($from, TicketStatus::Resolved, __('exceptions.already_resolved'));
            }

            if (! $from->canTransitionTo(TicketStatus::Resolved)) { // a draft is published first, an archived ticket restored first
                throw new InvalidStatusTransitionException($from, TicketStatus::Resolved);
            }

            $locked->update([
                'status' => TicketStatus::Resolved,
                'resolution_result' => $result,
                'resolution_summary' => $summary,
                'resolved_at' => now(),
                'resolved_by' => $actor->getKey(),
            ]);

            $this->recordHistory($locked, $from, TicketStatus::Resolved, $actor);
            $this->activity->log($locked, ActivityEvent::Resolved, [
                'result' => $result->value, 'summary' => Str::limit($summary, 200),
                ...$this->resolutionSnapshot($locked),
            ], causer: $actor);

            WorkItemStatusChanged::dispatch($locked, $from->value, TicketStatus::Resolved->value, $actor);

            Log::channel('domain')->info('Ticket resolved', ['ticket' => $locked->reference, 'result' => $result->value, 'actor_id' => $actor->getKey()]);

            return $locked;
        });
    }

    /**
     * Who held the ticket when it was resolved: stored in the "resolved" activity row (properties.assignees), the same
     * shape as the task_completed snapshot, so a report can credit the people of that moment and not today's assignees.
     * Reopening and resolving again writes a new row; the newest "resolved" row is the one that counts.
     *
     * @return array{assignees: list<array{id: int, name: string}>}
     */
    protected function resolutionSnapshot(Ticket $ticket): array
    {
        return ['assignees' => $ticket->assignees()->orderBy('users.id')->get(['users.id', 'users.name'])
            ->map(static fn (User $u): array => ['id' => (int) $u->id, 'name' => (string) $u->name])->values()->all()];
    }

    public function follow(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            if ($ticket->followers()->whereKey($user->getKey())->doesntExist()) {
                $ticket->followers()->attach($user->getKey());
                $this->activity->log($ticket, ActivityEvent::FollowerAdded, ['user' => $user->name], causer: $user);
            }
        });
    }

    public function unfollow(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            if ($ticket->followers()->detach($user->getKey()) > 0) {
                $this->activity->log($ticket, ActivityEvent::FollowerRemoved, ['user' => $user->name], causer: $user);
            }
        });
    }

    public function delete(Ticket $ticket): void
    {
        DB::transaction(fn () => $ticket->delete());
    }

    /**
     * @param  list<int|string>  $ids
     */
    private function syncAssignees(Ticket $ticket, array $ids, User $actor): void
    {
        $changes = $ticket->assignees()->sync($ids);

        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        $this->activity->log($ticket, ActivityEvent::AssigneesChanged, [
            'added' => User::query()->whereIn('id', $changes['attached'])->pluck('name')->all(),
            'removed' => User::query()->withTrashed()->whereIn('id', $changes['detached'])->pluck('name')->all(),
        ], causer: $actor);

        User::query()->whereIn('id', $changes['attached'])->get()->each(
            fn (User $assignee) => $ticket->status === TicketStatus::Draft ? null : UserAssigned::dispatch($ticket, $assignee, $actor),
        );
    }

    /**
     * @param  list<int|string>  $ids
     */
    private function syncFollowers(Ticket $ticket, array $ids, User $actor, bool $log = true): void
    {
        $changes = $ticket->followers()->sync(array_unique($ids));

        if ($log && ($changes['attached'] !== [] || $changes['detached'] !== [])) {
            $this->activity->log($ticket, ActivityEvent::FollowerAdded, [
                'added' => User::query()->whereIn('id', $changes['attached'])->pluck('name')->all(),
                'removed' => User::query()->withTrashed()->whereIn('id', $changes['detached'])->pluck('name')->all(),
            ], causer: $actor);
        }
    }

    /** A draft goes live only when the ticket is complete: description, a due date that has not passed, at least one assignee. */
    private function assertReadyToPublish(Ticket $ticket, TicketStatus $to): void
    {
        $missing = [];

        if (trim(strip_tags((string) $ticket->description)) === '') {
            $missing[] = __('ticket_drafts.missing.description');
        }

        if ($ticket->due_date === null) {
            $missing[] = __('ticket_drafts.missing.due_date');
        } elseif ($ticket->due_date->lt(now()->startOfDay())) {
            $missing[] = __('ticket_drafts.missing.due_date_past');
        }

        if ($ticket->assignees()->doesntExist()) {
            $missing[] = __('ticket_drafts.missing.assignees');
        }

        if ($missing !== []) {
            throw new InvalidStatusTransitionException(TicketStatus::Draft, $to, __('ticket_drafts.not_ready', ['missing' => implode(', ', $missing)]));
        }
    }

    private function recordHistory(Ticket $ticket, ?TicketStatus $from, TicketStatus $to, User $actor): void
    {
        TicketStatusHistory::query()->create([
            'ticket_id' => $ticket->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'owner' => $to->workflowOwner(),
            'changed_by' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }
}
