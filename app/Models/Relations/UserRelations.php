<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait UserRelations
{
    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsToMany<Ticket, $this> */
    public function assignedTickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_assignee')->withTimestamps();
    }

    /** @return BelongsToMany<Ticket, $this> */
    public function followedTickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_follower')->withTimestamps();
    }

    /** @return BelongsToMany<Task, $this> */
    public function assignedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_assignee')->withTimestamps();
    }

    /** @return HasMany<UserNotification, $this> */
    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }
}