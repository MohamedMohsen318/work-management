<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Services\Teams\TeamKinds;

final readonly class TicketPagePresenter
{
    public function __construct(
        private TicketPolicy $policy,
        private TicketLookupService $lookup,
        private TicketTimeService $time,
        private TicketClosureGuard $closure,
    ) {}

    /** @return array<string, mixed> */
    public function present(Ticket $ticket, User $viewer): array
    {
        $permissions = TicketPermissions::for($viewer, $ticket, $this->policy);
        $internal = $permissions->viewInternal;

        if ($internal) {
            $ticket->load(['company', 'team', 'creator', 'assignees', 'followers', 'attachments.uploader', 'links', 'comments.author', 'activities.actor']);
        }

        return [
            'ticket' => $ticket,
            'permissions' => $permissions,
            'internal' => $internal,
            'times' => $internal ? $this->time->formatted($ticket) : [],
            'transitions' => collect($this->transitionsFor($viewer, $ticket)),
            'users' => $internal ? $this->lookup->followers($viewer, $ticket) : collect(),
            'assigneeUsers' => $internal ? $this->lookup->assignees($viewer, $ticket) : collect(),
            'teams' => $internal ? $this->lookup->teams($viewer, $ticket) : collect(),
            'handoffTeams' => $internal ? $this->lookup->allTeams() : collect(),
            'companies' => $permissions->update ? $this->lookup->companies($ticket) : collect(),
            'categories' => TicketCategory::cases(),
            'priorities' => Priority::cases(),
            'isFollowing' => $internal && $ticket->followers->contains($viewer),
            'openTasks' => $internal ? $this->closure->openTasks($ticket) : [],
            'cluster' => $ticket->cluster,
        ];
    }

    /** @return list<TicketStatus> */
    private function transitionsFor(User $viewer, Ticket $ticket): array
    {
        $rows = TicketStatus::transitionsFor($viewer->role, TeamKinds::ofTicket($ticket));

        return $rows[$ticket->status->value] ?? [];
    }
}
