<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\ChecklistItemBehavior;
use App\Models\Relations\ChecklistItemRelations;
use Illuminate\Database\Eloquent\Model;

class ChecklistItem extends Model
{
    use ChecklistItemRelations, ChecklistItemBehavior;

    protected $fillable = [
        'task_id',
        'title',
        'is_done',
        'position',
        'completed_at',
    ];

    protected $casts = [
        'is_done' => 'boolean',
        'completed_at' => 'datetime',
    ];
}