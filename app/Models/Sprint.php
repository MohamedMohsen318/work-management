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

    public function durationInDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }
}
