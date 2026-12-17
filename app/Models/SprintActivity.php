<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SprintActivityAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One audited thing that happened to a sprint (architecture paper 2.6.1). Never edited, so there is no updated_at. */
class SprintActivity extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['sprint_id', 'actor_id', 'action', 'meta', 'created_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['action' => SprintActivityAction::class, 'meta' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Sprint, $this> */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
