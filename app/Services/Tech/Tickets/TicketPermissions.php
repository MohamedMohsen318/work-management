<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use Illuminate\Auth\Access\Response;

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

    public static function for(User $user, Ticket $ticket, TicketPolicy $policy): self
    {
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
}
