<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property-read string $initials
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'name', 'username', 'email', 'password', 'role', 'team_id', 'locale',
        'notify_by_email', 'is_active', 'last_login_at',
    ];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'notify_by_email' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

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

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Notifications and mails are rendered in the recipient's own language. */
    public function preferredLocale(): string
    {
        return $this->locale ?: config('app.locale');
    }

    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    public function canManageProjects(): bool
    {
        return $this->role->canManageProjects();
    }

    public function getInitialsAttribute(): string
    {
        return Str::of($this->name)->explode(' ')->filter()->map(fn (string $part): string => Str::upper(Str::substr($part, 0, 1)))->take(2)->implode('');
    }
}
