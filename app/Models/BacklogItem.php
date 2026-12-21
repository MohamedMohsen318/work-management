<?php

namespace App\Models;

use App\Enums\Priority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BacklogItem extends Model
{
    protected $fillable = [
        'title',
        'description',
        'priority',
        'created_by',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
