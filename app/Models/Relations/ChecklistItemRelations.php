<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Task;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait ChecklistItemRelations
{
    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
