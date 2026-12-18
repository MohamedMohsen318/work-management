<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Reminder;
use Illuminate\Database\Eloquent\Builder;

trait ReminderScopes
{
    /**
     * Reminders whose time has come and that were not delivered yet.
     *
     * @param  Builder<Reminder>  $query
     * @return Builder<Reminder>
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNull('sent_at')->where('remind_at', '<=', now());
    }
}
