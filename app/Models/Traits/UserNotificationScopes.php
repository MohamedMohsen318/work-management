<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Builder;

trait UserNotificationScopes
{
    /**
     * @param  Builder<UserNotification>  $query
     * @return Builder<UserNotification>
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }
}