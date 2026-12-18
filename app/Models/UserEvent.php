<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserEventAction;
use App\Models\Relations\UserEventRelations;
use App\Models\Traits\UserEventBehavior;
use Illuminate\Database\Eloquent\Model;

class UserEvent extends Model
{
    use UserEventBehavior, UserEventRelations;

    protected $fillable = [
        'user_id',
        'actor_id',
        'action',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'action' => UserEventAction::class,
        'meta' => 'array',
        'created_at' => 'datetime',
    ];
}
