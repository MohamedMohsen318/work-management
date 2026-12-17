<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\ActivityRecorder;
use App\Enums\ResolutionResult;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Events\WorkItemPriorityChanged;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The ticket facade controllers talk to. It owns create / edit / delete; status work lives in
 * TicketWorkflowService and people in TicketPeopleService. Every mutating method runs in one transaction.
 */
class TicketService
{
    public function __construct(
        private readonly AttachmentService $attachments,
        private readonly TicketAttachmentGuard $attachmentGuard,
        private readonly LinkService $links,
        private readonly TicketWorkflowService $workflow,
        private readonly TicketPeopleService $people,
        private readonly ActivityRecorder $activityRecorder,
        private readonly TicketShareService $shares,
        private readonly IssueClusterService $clusters,
    ) {}

    /**
     * @param  array<string, mixed>  $data  title, description, team_id, category, priority, due_date, needs_tech, assignee_ids, follower_ids, links, context
     * @param  list<UploadedFile>  $files
     */
    public function create(array $data, User $actor, array $files = []): Ticket
    {
        $this->people->assertAllowed($data, $actor);

        $storedPaths = [];

        try {
            $ticket = DB::transaction(function () use ($data, $actor, $files, &$storedPaths): Ticket {
                $ticket = (new Ticket([
                    'title' => $data['title'],
                    'description' => RichText::sanitize($data['description'] ?? '') ?? '',
                    'context' => $data['context'] ?? null,
                    'team_id' => $data['team_id'],
                    'category' => $data['category'],
                    'priority' => $data['priority'],
                    'needs_tech' => (bool) ($data['needs_tech'] ?? false),
                    'company_id' => $data['company_id'] ?? null,
                    'reporter_name' => $data['reporter_name'] ?? null,
                    'due_date' => $data['due_date'] ?? null,
                ]))->openedBy($actor, draft: ! empty($data['draft']));
                $ticket->save(); // the observer assigns the reference, then writes the "created" row

                $this->workflow->recordHistory($ticket, null, $ticket->status, $actor);
                $this->people->syncAssignees($ticket, Arr::wrap($data['assignee_ids'] ?? []), $actor);
                $this->people->syncFollowers($ticket, array_merge(Arr::wrap($data['follower_ids'] ?? []), [$actor->getKey()]), $actor, log: false);
                $this->links->addMany($ticket, Arr::wrap($data['links'] ?? []), $actor);

                // One file at a time, so a failure on a later file still knows which earlier ones to remove.
                $this->attachmentGuard->assertWithin($ticket, $files);

                foreach ($files as $file) {
                    $storedPaths[] = $this->attachments->store($file, $ticket, $actor)->path;
                }

                return $ticket;
            });
        } catch (\Throwable $e) {
            $this->attachments->purgePaths($storedPaths); // a rollback does not remove files already written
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
            $this->people->assertAllowed($data, $actor, $locked);
            $oldPriority = $locked->priority;

            if (array_key_exists('description', $data)) {
                $data['description'] = RichText::sanitize($data['description']) ?? '';
            }

            $oldCompanyId = $locked->company_id;
            $oldTeamId = $locked->team_id;
            $oldNeedsTech = $locked->needs_tech;

            $locked->fill(Arr::only($data, ['title', 'description', 'team_id', 'category', 'priority', 'due_date', 'needs_tech', 'context', 'company_id', 'reporter_name']))->save();

            // Moving a ticket between companies is its own audit event, so the ticket page can say what changed (2.5).
            if (array_key_exists('company_id', $data) && (int) $oldCompanyId !== (int) $locked->company_id) {
                $to = $this->companyName($locked->company_id);

                $this->activityRecorder->record($locked, TicketActivityAction::CompanyChanged, $actor, [
                    'from' => $this->companyName($oldCompanyId),
                    'to' => $to,
                    'name' => $to ?? __('company.general'),
                ]);
            }

            // A company change re-runs the cluster pairing rules: a company cluster that no longer matches the
            // ticket's company lets the ticket go, and a system cluster keeps it (paper 4.8.1).
            if (array_key_exists('company_id', $data) && (int) $oldCompanyId !== (int) $locked->company_id) {
                $this->clusters->revalidateCompany($locked, $oldCompanyId, $locked->company_id, $actor);
            }

            // Paper 5.5: the two columns that used to ride on the generic diff are their own events.
            if ((int) $oldTeamId !== (int) $locked->team_id) {
                $this->activityRecorder->record($locked, TicketActivityAction::TeamChanged, $actor, [
                    'from' => $oldTeamId === null ? null : (string) $oldTeamId,
                    'to' => $locked->team_id === null ? null : (string) $locked->team_id,
                    'name' => (string) ($locked->team()->value('name') ?? ''),
                ]);
            }

            if ((bool) $oldNeedsTech !== (bool) $locked->needs_tech) {
                $this->activityRecorder->record($locked, TicketActivityAction::Reclassified, $actor, [
                    'from' => $oldNeedsTech ? 'tech' : 'operations',
                    'to' => $locked->needs_tech ? 'tech' : 'operations',
                ]);
            }

            if ($locked->priority !== $oldPriority) {
                $this->activityRecorder->record($locked, TicketActivityAction::PriorityChanged, $actor, ['from' => $oldPriority->value, 'to' => $locked->priority->value]);
                WorkItemPriorityChanged::dispatch($locked, $oldPriority->value, $locked->priority->value, $actor);
            }

            if (array_key_exists('assignee_ids', $data)) {
                $this->people->syncAssignees($locked, Arr::wrap($data['assignee_ids']), $actor);
            }

            if (array_key_exists('follower_ids', $data)) {
                $this->people->syncFollowers($locked, array_merge(Arr::wrap($data['follower_ids']), [$locked->created_by]), $actor);
            }

            return $locked->refresh();
        });
    }

    /** The name a company id had, or null for the general ticket. */
    private function companyName(mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $name = Company::query()->withTrashed()->whereKey($id)->value('name');

        return is_string($name) ? $name : null;
    }

    public function changeStatus(Ticket $ticket, TicketStatus $to, User $actor, ?int $receivingTeamId = null, ?string $note = null, ?string $closureReason = null): Ticket
    {
        return $this->workflow->changeStatus($ticket, $to, $actor, $receivingTeamId, $note, $closureReason);
    }

    public function resolve(Ticket $ticket, ResolutionResult $result, string $summary, User $actor, ?string $closureReason = null): Ticket
    {
        return $this->workflow->resolve($ticket, $result, $summary, $actor, $closureReason);
    }

    public function follow(Ticket $ticket, User $user): void
    {
        $this->people->follow($ticket, $user);
    }

    public function unfollow(Ticket $ticket, User $user): void
    {
        $this->people->unfollow($ticket, $user);
    }

    /**
     * Deleting a ticket kills its client link in the same transaction (paper 6.2, G-4): a restored ticket comes back
     * without one, because the hash is cleared before the row is soft-deleted.
     */
    public function delete(Ticket $ticket): void
    {
        DB::transaction(function () use ($ticket): void {
            $this->shares->revoke($ticket);
            $ticket->delete();
        });
    }
}
