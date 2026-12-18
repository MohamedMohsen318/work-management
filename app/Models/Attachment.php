<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\AttachmentRelations;
use App\Models\Traits\AttachmentBehavior;
use App\Observers\AttachmentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A private file hung on a ticket, a task, a ticket comment or a task comment. Four foreign keys, and a
 * CHECK that exactly one of them is set; there is no morph pair any more, so the database itself refuses a row that
 * names no parent or two.
 *
 * The row outlives nothing: the physical file is deleted when the row is force deleted, never when it is only soft
 * deleted (deleting a comment takes its files out of the bin, not off the disk).
 */
#[ObservedBy([AttachmentObserver::class])]
class Attachment extends Model
{
    use AttachmentBehavior, AttachmentRelations, SoftDeletes;

    protected $fillable = [
        'ticket_id',
        'task_id',
        'ticket_comment_id',
        'task_comment_id',
        'user_id',
        'deleted_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];
}
