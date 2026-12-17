<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskActivityAction;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One audited thing that happened to a task (architecture paper 2.6.1). Never edited, so there is no updated_at. */
class TaskActivity extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['task_id', 'actor_id', 'action', 'from_status', 'to_status', 'sprint_id', 'meta', 'created_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'action' => TaskActivityAction::class,
            'from_status' => TaskStatus::class,
            'to_status' => TaskStatus::class,
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<Sprint, $this> */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
