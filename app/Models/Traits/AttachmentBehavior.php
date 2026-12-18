<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketComment;
use Illuminate\Support\Number;

trait AttachmentBehavior
{
    /**
     * The ticket or task the file belongs to, following a comment to its item. Null when the parent row is gone, which
     * the policies answer with a 404 rather than an exception.
     */
    public function subject(): Ticket|Task|null
    {
        return match (true) {
            $this->ticket_id !== null => $this->ticket,
            $this->task_id !== null => $this->task,
            $this->ticket_comment_id !== null => $this->ticketComment?->ticket,
            $this->task_comment_id !== null => $this->taskComment?->task,
            default => null,
        };
    }

    /** The comment the file hangs on, when it hangs on one. */
    public function comment(): TicketComment|TaskComment|null
    {
        return $this->ticketComment ?? $this->taskComment;
    }

    public function humanSize(): string
    {
        return (string) Number::fileSize((int) $this->size, 1);
    }

    public function extension(): string
    {
        return strtoupper(pathinfo($this->original_name, PATHINFO_EXTENSION));
    }
}
