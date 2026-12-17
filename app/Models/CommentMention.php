<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One @mention, written once at write time (paper 2.7.3): a row, not a regex run at read time. Exactly one of the two
 * comment columns is set, which the table's CHECK constraint enforces.
 */
class CommentMention extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['user_id', 'ticket_comment_id', 'task_comment_id', 'created_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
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
}
