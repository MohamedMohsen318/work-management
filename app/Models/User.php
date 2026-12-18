<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Relations\UserRelations;
use App\Models\Traits\UserBehavior;
use App\Models\Traits\UserScopes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property-read string $initials
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes, UserBehavior, UserRelations, UserScopes;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'team_id',
        'locale',
        'notify_by_email',
        'is_active',
        'last_login_at',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
        'role' => UserRole::class,
        'notify_by_email' => 'boolean',
        'is_active' => 'boolean',
    ];
}
