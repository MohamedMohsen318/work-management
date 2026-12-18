<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommentVisibility;
use App\Models\Relations\TicketCommentRelations;
use App\Models\Traits\TicketCommentBehavior;
use Database\Factories\TicketCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A comment on a ticket. Two threads share this table: internal notes staff write for each other, and
 * customer updates that are stored and shown to staff in their own thread. The visibility column is the whole
 * difference, and it is an enum, not a free string.
 *
 * The author is SET NULL on delete, so a deleted account never erases what it wrote.
 */
class TicketComment extends Model
{
    /** @use HasFactory<TicketCommentFactory> */
    use HasFactory, SoftDeletes, TicketCommentBehavior, TicketCommentRelations;

    protected $fillable = [
        'ticket_id',
        'author_id',
        'body',
        'visibility',
        'edited_at',
        'deleted_by',
    ];

    protected $casts = [
        'visibility' => CommentVisibility::class,
        'edited_at' => 'datetime',
        'created_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];
}
