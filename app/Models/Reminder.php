<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\ReminderRelations;
use App\Models\Traits\ReminderScopes;
use Illuminate\Database\Eloquent\Model;

class Reminder extends Model
{
    use ReminderRelations, ReminderScopes;

    protected $fillable = [
        'remindable_type',
        'remindable_id',
        'user_id',
        'created_by',
        'message',
        'remind_at',
        'sent_at',
    ];

    protected $casts = [
        'remind_at' => 'datetime',
        'sent_at' => 'datetime',
    ];
}
