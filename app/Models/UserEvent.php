<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserEventAction;
use App\Models\Relations\UserEventRelations;
use App\Models\Traits\UserEventBehavior;
use Illuminate\Database\Eloquent\Model;

/** One audited thing that happened to an account. Never edited, so no updated_at. */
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
