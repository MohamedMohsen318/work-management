<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Relations\TaskRelations;
use App\Models\Traits\TaskScopes;
use App\Models\Traits\TaskState;
use App\Models\Traits\TaskVisibility;
use App\Observers\TaskObserver;
use Carbon\CarbonInterface;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([TaskObserver::class])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, SoftDeletes, TaskRelations, TaskScopes, TaskState, TaskVisibility;

    /** @var list<string> */
    protected $fillable = [
        'reference', 'title', 'description', 'status', 'priority', 'team_id', 'sprint_id', 'ticket_id',
        'due_date', 'blocked_reason', 'blocked_at', 'carried_over_from_sprint_id', 'carry_over_reason',
        'completed_at', 'created_by', 'points',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => Priority::class,
            'due_date' => 'date',
            'blocked_at' => 'datetime',
            'points' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * The calendar day ('Y-m-d') a due date is judged against: the date part only, never the time of day.
     * scopeOverdue, isOverdue() and the raw SQL of TaskInsightService all compare a due date with this string, so
     * "overdue" means the same thing whether the due date is a date, a datetime or missing.
     *
     * Public (not private) because TaskInsightService builds raw SQL outside this class and must share the rule.
     */
    public static function dueDay(?CarbonInterface $moment = null): string
    {
        return ($moment ?? now())->toDateString();
    }
}
