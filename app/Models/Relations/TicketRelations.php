<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Link;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait TicketRelations
{
    /**
     * The customer as a company. withTrashed() on purpose: a company is soft-deleted while its archived tickets keep
     * pointing at it, and a report printed later must still name it.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    /** The recurrence cluster this ticket is an occurrence of, if any. @return BelongsTo<IssueCluster, $this> */
    public function cluster(): BelongsTo
    {
        return $this->belongsTo(IssueCluster::class, 'cluster_id')->withTrashed();
    }

    /** Who overrode the open-task rule to close this ticket. @return BelongsTo<User, $this> */
    public function closedWithOpenTasksBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_with_open_tasks_by')->withTrashed();
    }

    /** @return BelongsToMany<User, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_assignee')->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_follower')->withTimestamps();
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<TicketComment, $this> every comment on the ticket, both threads, oldest first */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->oldest();
    }

    /** @return HasMany<TicketComment, $this> the notes staff write for each other */
    public function internalComments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->where('visibility', 'internal')->oldest();
    }

    /** @return HasMany<TicketComment, $this> the updates that are stored for the customer thread */
    public function customerComments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->where('visibility', 'customer')->oldest();
    }

    /** @return HasMany<Attachment, $this> the files hung on the ticket itself */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return MorphMany<Link, $this> */
    public function links(): MorphMany
    {
        return $this->morphMany(Link::class, 'linkable');
    }

    /** @return MorphMany<Reminder, $this> */
    public function reminders(): MorphMany
    {
        return $this->morphMany(Reminder::class, 'remindable');
    }

    /** @return HasMany<TicketActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class)->latest('created_at')->latest('id');
    }
}
