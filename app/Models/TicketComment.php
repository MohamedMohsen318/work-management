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
