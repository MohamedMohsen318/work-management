<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\TaskComment;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Somebody was named in a comment (paper 2.7.3). The comment is one of the two tables phase 5 created, so the event
 * carries either; its subject() says which item to link in the notification.
 */
final class UserMentioned implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly TicketComment|TaskComment $comment,
        public readonly User $mentioned,
    ) {}
}
