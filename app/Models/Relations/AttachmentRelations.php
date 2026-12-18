<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait AttachmentRelations
{
    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<TicketComment, $this> */
    public function ticketComment(): BelongsTo
    {
        return $this->belongsTo(TicketComment::class);
    }

    /** @return BelongsTo<TaskComment, $this> */
    public function taskComment(): BelongsTo
    {
        return $this->belongsTo(TaskComment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
