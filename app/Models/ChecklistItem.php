<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistItem extends Model
{
    /** @var list<string> */
    protected $fillable = ['task_id', 'title', 'is_done', 'position', 'completed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_done' => 'boolean', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
