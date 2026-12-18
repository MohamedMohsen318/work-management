<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Sprint;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait SprintActivityRelations
{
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
