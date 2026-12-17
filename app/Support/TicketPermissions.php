<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Services\TicketLookupService;
use App\Services\TicketTimeService;
use Illuminate\Auth\Access\Response;

/** Every TicketPolicy answer the ticket page needs, asked once per page through one policy instance. */
final readonly class TicketPermissions
{
    private function __construct(
        public bool $viewInternal,
        public bool $update,
        public bool $changeStatus,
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
    ) {}

    public static function for(User $user, Ticket $ticket): self
    {
        $policy = app(TicketPolicy::class);
        $attach = $policy->attach($user, $ticket);

        return new self(
            viewInternal: $policy->viewInternal($user, $ticket),
            update: $policy->update($user, $ticket),
            changeStatus: $policy->changeStatus($user, $ticket),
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
            $ticket->load(['company', 'team', 'creator', 'assignees', 'followers', 'attachments.uploader', 'links', 'comments.author', 'activities.causer', 'statusHistories']);
        }

        $lookup = app(TicketLookupService::class);

        return [
            'ticket' => $ticket,
            'permissions' => $permissions,
            'internal' => $internal,
            'times' => $internal ? app(TicketTimeService::class)->formatted($ticket) : [],
            'transitions' => collect($ticket->status->allowedTransitions()),
            'users' => $internal ? $lookup->followers($viewer, $ticket) : collect(), // followers and reminders
            'assigneeUsers' => $internal ? $lookup->assignees($viewer, $ticket) : collect(),
            'teams' => $internal ? $lookup->teams($viewer, $ticket) : collect(),
            'companies' => $permissions->update ? $lookup->companies($ticket) : collect(),
            'categories' => TicketCategory::cases(),
            'priorities' => Priority::cases(),
            'isFollowing' => $internal && $ticket->followers->contains($viewer),
        ];
    }
}
