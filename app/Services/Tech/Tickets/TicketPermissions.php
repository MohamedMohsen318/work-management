<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Services\Tech\Tickets\TicketClosureGuard;
use App\Services\Tech\Tickets\TicketLookupService;
use App\Services\Tech\Tickets\TicketTimeService;
use Illuminate\Auth\Access\Response;

/** Every TicketPolicy answer the ticket page needs, asked once per page through one policy instance. */
final readonly class TicketPermissions
{
    private function __construct(
        public bool $viewInternal,
        public bool $update,
        public bool $changeStatus,
        public bool $assign,
        public bool $manageShare,
        public bool $viewStranded,
        public bool $resolve,
        public bool $comment,
        public bool $follow,
        public bool $remind,
        public bool $attach,
        public bool $delete,
        public bool $share,
        public bool $publish,
        public bool $archive,
        public bool $unarchive,
        public bool $close,
    ) {}

    public static function for(User $user, Ticket $ticket): self
    {
        $policy = app(TicketPolicy::class);
        $attach = $policy->attach($user, $ticket);

        return new self(
            viewInternal: $policy->viewInternal($user, $ticket),
            update: $policy->update($user, $ticket),
            changeStatus: $policy->changeStatus($user, $ticket),
            assign: $policy->assign($user, $ticket),
            manageShare: $policy->manageShare($user, $ticket),
            viewStranded: $policy->viewStranded($user, $ticket),
            resolve: $policy->resolve($user, $ticket),
            comment: $policy->comment($user, $ticket),
            follow: $policy->follow($user, $ticket),
            remind: $policy->remind($user, $ticket),
            attach: $attach instanceof Response ? $attach->allowed() : $attach,
            delete: $policy->delete($user, $ticket),
            share: $policy->share($user, $ticket),
            publish: $policy->publish($user, $ticket),
            archive: $policy->archive($user, $ticket),
            unarchive: $policy->unarchive($user, $ticket),
            close: $policy->close($user, $ticket),
        );
    }

    /**
     * The view data of tickets/show. Staff-only data is not even loaded for a client (T-02).
     *
     * @return array<string, mixed>
     */
    public static function present(Ticket $ticket, User $viewer): array
    {
        $permissions = self::for($viewer, $ticket);
        $internal = $permissions->viewInternal;

        if ($internal) {
            $ticket->load(['company', 'team', 'creator', 'assignees', 'followers', 'attachments.uploader', 'links', 'comments.author', 'activities.actor']);
        }

        $lookup = app(TicketLookupService::class);

        return [
            'ticket' => $ticket,
            'permissions' => $permissions,
            'internal' => $internal,
            'times' => $internal ? app(TicketTimeService::class)->formatted($ticket) : [],
            'transitions' => collect(self::transitionsFor($viewer, $ticket)),
            'users' => $internal ? $lookup->followers($viewer, $ticket) : collect(), // followers and reminders
            'assigneeUsers' => $internal ? $lookup->assignees($viewer, $ticket) : collect(),
            'teams' => $internal ? $lookup->teams($viewer, $ticket) : collect(),
            'handoffTeams' => $internal ? $lookup->allTeams() : collect(),
            'companies' => $permissions->update ? $lookup->companies($ticket) : collect(),
            'categories' => TicketCategory::cases(),
            'priorities' => Priority::cases(),
            'isFollowing' => $internal && $ticket->followers->contains($viewer),
            // The open tasks the closure guard looks at, so the page can name them and link to each one.
            'openTasks' => $internal ? app(TicketClosureGuard::class)->openTasks($ticket) : [],
            'cluster' => $ticket->cluster,
        ];
    }

    /**
     * The moves the viewer may make from the ticket's current status: the machine, narrowed to the role
     * and to the kind of team that holds the ticket.
     *
     * @return list<TicketStatus>
     */
    private static function transitionsFor(User $viewer, Ticket $ticket): array
    {
        $rows = TicketStatus::transitionsFor($viewer->role, TeamKinds::ofTicket($ticket));

        return $rows[$ticket->status->value] ?? [];
    }
}
