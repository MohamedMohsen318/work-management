<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\CommentMentionRelations;
use App\Models\Traits\CommentMentionBehavior;
use Illuminate\Database\Eloquent\Model;

/**
 * One @mention, written once at write time: a row, not a regex run at read time. Exactly one of the two
 * comment columns is set, which the table's CHECK constraint enforces.
 */
class CommentMention extends Model
{
    use CommentMentionBehavior, CommentMentionRelations;

    protected $fillable = [
        'user_id',
        'ticket_comment_id',
        'task_comment_id',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
