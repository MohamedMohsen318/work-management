<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\TaskCommentRelations;
use App\Models\Traits\TaskCommentBehavior;
use Database\Factories\TaskCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A comment on a task. Tasks are internal work, so there is no visibility column here. */
class TaskComment extends Model
{
    /** @use HasFactory<TaskCommentFactory> */
    use HasFactory, SoftDeletes, TaskCommentBehavior, TaskCommentRelations;

    protected $fillable = [
        'task_id',
        'author_id',
        'body',
        'edited_at',
        'deleted_by',
    ];

    protected $casts = [
        'edited_at' => 'datetime',
        'created_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];
}
