<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Relations\LinkRelations;
use Illuminate\Database\Eloquent\Model;

class Link extends Model
{
    use LinkRelations;

    protected $fillable = [
        'linkable_type',
        'linkable_id',
        'user_id',
        'title',
        'url',
    ];

    protected $casts = [];
}
