<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Fired (after the surrounding transaction commits) when a ticket or task changes status. */
final class WorkItemStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Ticket|Task $subject,
        public readonly string $from,
        public readonly string $to,
        public readonly User $actor,
    ) {}
}
