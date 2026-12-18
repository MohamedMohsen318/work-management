<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationType;
use App\Models\Relations\UserNotificationRelations;
use App\Models\Traits\UserNotificationBehavior;
use App\Models\Traits\UserNotificationScopes;
use Illuminate\Database\Eloquent\Model;

class UserNotification extends Model
{
    use UserNotificationBehavior, UserNotificationRelations, UserNotificationScopes;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'body',
        'data',
        'read_at',
    ];

    protected $casts = [
        'type' => NotificationType::class,
        'data' => 'array',
        'read_at' => 'datetime',
    ];
}
