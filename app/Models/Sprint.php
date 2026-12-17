<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SprintStatus;
use App\Models\Relations\SprintRelations;
use App\Models\Traits\SprintScopes;
use App\Models\Traits\SprintState;
use App\Models\Traits\SprintVisibility;
use App\Observers\SprintObserver;
use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([SprintObserver::class])]
class Sprint extends Model
{
    /** @use HasFactory<SprintFactory> */
    use HasFactory, SoftDeletes, SprintRelations, SprintScopes, SprintState, SprintVisibility;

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
}
