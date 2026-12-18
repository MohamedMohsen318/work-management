<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\TaskComment;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class UserMentioned implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly TicketComment|TaskComment $comment,
        public readonly User $mentioned,
    ) {}
}
