<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\AttachmentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Number;

/**
 * A private file hung on a ticket, a task, a ticket comment or a task comment (paper 2.7.2). Four foreign keys, and a
 * CHECK that exactly one of them is set; there is no morph pair any more, so the database itself refuses a row that
 * names no parent or two.
 *
 * The row outlives nothing: the physical file is deleted when the row is force deleted, never when it is only soft
 * deleted (deleting a comment takes its files out of the bin, not off the disk).
 */
#[ObservedBy([AttachmentObserver::class])]
class Attachment extends Model
{
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'ticket_id', 'task_id', 'ticket_comment_id', 'task_comment_id',
        'user_id', 'deleted_by', 'disk', 'path', 'original_name', 'mime_type', 'size',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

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
