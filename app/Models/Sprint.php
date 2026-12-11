<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SprintStatus;
use App\Observers\SprintObserver;
use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

#[ObservedBy([SprintObserver::class])]
class Sprint extends Model
{
    /** @use HasFactory<SprintFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'name', 'team_id', 'goal', 'status', 'start_date', 'end_date', 'active_team_id',
        'created_by', 'completed_at', 'completed_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SprintStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'completed_at' => 'datetime',
        ];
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

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return MorphMany<ActivityLog, $this> */
    public function activities(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('created_at');
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Active->value);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeAcceptingTasks(Builder $query): Builder
    {
        return $query->whereIn('status', [SprintStatus::Planned->value, SprintStatus::Active->value]);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Sprint>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, fn (Builder $q, string $t) => $q->where(fn (Builder $i) => $i->where('name', 'like', "%{$t}%")->orWhereHas('team', fn (Builder $tm) => $tm->where('name', 'like', "%{$t}%"))))
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['team_id'] ?? null, fn (Builder $q, $v) => $q->where('team_id', $v));
    }

    /**
     * A sprint outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
     * before any policy or form request runs. Without a signed-in user (console, jobs) nothing is filtered.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();

        if ($user instanceof User) {
            $query->visibleTo($user);
        }

        return $query->first();
    }

    /**
     * The visibility rule of sprints (docs/qa/permission-target.md, T-01/T-02), used by every list, counter and lookup:
     * admins and project managers see everything; a member sees the sprints of their team plus the ones they
     * created (sprints have no assignees or followers); a client (stakeholder) sees no sprint at all.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canManageProjects()) {
            return $query;
        }

        if (! $user->role->canWork()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('sprints.created_by', $user->id);

            if ($user->team_id !== null) {
                $q->orWhere('sprints.team_id', $user->team_id);
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded sprint (SprintPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->canManageProjects()) {
            return true;
        }

        if (! $user->role->canWork()) {
            return false;
        }

        return ($user->team_id !== null && (int) $this->team_id === (int) $user->team_id) || (int) $this->created_by === (int) $user->id;
    }

    public function durationInDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }
}
