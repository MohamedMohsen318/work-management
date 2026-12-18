<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Relations\TicketRelations;
use App\Models\Traits\TicketBehavior;
use App\Models\Traits\TicketScopes;
use App\Models\Traits\TicketVisibility;
use App\Observers\TicketObserver;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property IssueCluster|null $cluster the recurrence cluster this ticket is an occurrence of
 */
#[ObservedBy([TicketObserver::class])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, SoftDeletes, TicketBehavior, TicketRelations, TicketScopes, TicketVisibility;

    protected $fillable = [
        'reference',
        'title',
        'description',
        'context',
        'team_id',
        'category',
        'priority',
        'needs_tech',
        'due_date',
        'company_id',
        'reporter_name',
    ];

    protected $casts = [
        'category' => TicketCategory::class,
        'priority' => Priority::class,
        'status' => TicketStatus::class,
        'resolution_result' => ResolutionResult::class,
        'context' => 'array',
        'needs_tech' => 'boolean',
        'due_date' => 'datetime',
        'resolved_at' => 'datetime',
        'share_expires_at' => 'datetime',
        'occurrence_number' => 'integer',
    ];
}
