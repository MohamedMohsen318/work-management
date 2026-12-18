<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskActivityAction;
use App\Enums\TaskStatus;
use App\Models\Traits\TaskActivityBehavior;
use App\Models\Relations\TaskActivityRelations;
use Illuminate\Database\Eloquent\Model;

/** One audited thing that happened to a task. Never edited, so there is no updated_at. */
class TaskActivity extends Model
{
    use TaskActivityRelations, TaskActivityBehavior;

    protected $fillable = [
        'task_id',
        'actor_id',
        'action',
        'from_status',
        'to_status',
        'sprint_id',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'action' => TaskActivityAction::class,
        'from_status' => TaskStatus::class,
        'to_status' => TaskStatus::class,
        'meta' => 'array',
        'created_at' => 'datetime',
    ];
}