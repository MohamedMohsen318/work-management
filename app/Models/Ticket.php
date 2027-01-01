<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Traits\HasTicketRelationsTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * @property TicketStatus $status
 */
class Ticket extends Model
{
    use HasTicketRelationsTrait;

    protected $fillable = [
        'number',
        'title',
        'description',
        'category_id',
        'status',
        'priority',
        'assignee_id',
        'due_date',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'due_date' => 'date',
        ];
    }
}
