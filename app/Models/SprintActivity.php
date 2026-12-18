<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SprintActivityAction;
use App\Models\Relations\SprintActivityRelations;
use App\Models\Traits\SprintActivityBehavior;
use Illuminate\Database\Eloquent\Model;

class SprintActivity extends Model
{
    use SprintActivityBehavior, SprintActivityRelations;

    protected $fillable = [
        'sprint_id',
        'actor_id',
        'action',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'action' => SprintActivityAction::class,
        'meta' => 'array',
        'created_at' => 'datetime',
    ];
}
