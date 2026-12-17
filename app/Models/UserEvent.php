<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserEventAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One audited thing that happened to an account (architecture paper 2.6.1). Never edited, so no updated_at. */
class UserEvent extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['user_id', 'actor_id', 'action', 'meta', 'created_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['action' => UserEventAction::class, 'meta' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
