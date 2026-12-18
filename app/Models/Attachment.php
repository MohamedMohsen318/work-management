<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\AttachmentRelations;
use App\Models\Traits\AttachmentBehavior;
use App\Observers\AttachmentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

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
