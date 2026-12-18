<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TeamKind;
use App\Models\Relations\TeamRelations;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory, TeamRelations;

    protected $fillable = [
        'name',
        'slug',
        'kind',
        'description',
    ];

    protected $casts = [
        'kind' => TeamKind::class,
    ];
}
