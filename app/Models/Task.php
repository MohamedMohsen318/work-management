<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Relations\TaskRelations;
use App\Models\Traits\TaskBehavior;
use App\Models\Traits\TaskScopes;
use App\Models\Traits\TaskState;
use App\Models\Traits\TaskVisibility;
use App\Observers\TaskObserver;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([TaskObserver::class])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, SoftDeletes, TaskBehavior, TaskRelations, TaskScopes, TaskState, TaskVisibility;

    protected $fillable = [
        'reference',
        'title',
        'description',
        'status',
        'priority',
        'team_id',
        'sprint_id',
        'ticket_id',
        'due_date',
        'blocked_reason',
        'blocked_at',
        'carried_over_from_sprint_id',
        'carry_over_reason',
        'completed_at',
        'created_by',
        'points',
    ];

    protected $casts = [
        'status' => TaskStatus::class,
        'priority' => Priority::class,
        'due_date' => 'date',
        'blocked_at' => 'datetime',
        'points' => 'integer',
        'completed_at' => 'datetime',
    ];
}
