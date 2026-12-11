<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class ChecklistItem extends Model
{
    /** @var list<string> */
    protected $fillable = ['task_id', 'title', 'is_done', 'position', 'completed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_done' => 'boolean', 'completed_at' => 'datetime'];
    }

    /** An item of a task the person cannot see does not exist for them (404). */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();

        if ($user instanceof User) {
            $query->whereHas('task', fn ($task) => $task->visibleTo($user));
        }

        return $query->first();
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
