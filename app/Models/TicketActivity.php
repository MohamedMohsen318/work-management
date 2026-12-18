<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Enums\WorkflowOwner;
use App\Models\Relations\TicketActivityRelations;
use App\Models\Traits\TicketActivityBehavior;
use Illuminate\Database\Eloquent\Model;

/**
 * One audited thing that happened to a ticket. A row is never edited: there is no
 * updated_at, and the status pair and the workflow owners live in columns so a report can read them without
 * opening the payload.
 */
class TicketActivity extends Model
{
    use TicketActivityBehavior, TicketActivityRelations;

    protected $fillable = [
        'ticket_id',
        'actor_id',
        'action',
        'from_status',
        'to_status',
        'from_workflow_owner',
        'to_workflow_owner',
        'from_team_id',
        'to_team_id',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'action' => TicketActivityAction::class,
        'from_status' => TicketStatus::class,
        'to_status' => TicketStatus::class,
        'from_workflow_owner' => WorkflowOwner::class,
        'to_workflow_owner' => WorkflowOwner::class,
        'meta' => 'array',
        'created_at' => 'datetime',
    ];
}
