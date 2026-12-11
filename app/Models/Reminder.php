<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Reminder extends Model
{
    /** @var list<string> */
    protected $fillable = ['remindable_type', 'remindable_id', 'user_id', 'created_by', 'message', 'remind_at', 'sent_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['remind_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function remindable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Reminders whose time has come and that were not delivered yet.
     *
     * @param  Builder<Reminder>  $query
     * @return Builder<Reminder>
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNull('sent_at')->where('remind_at', '<=', now());
    }
}
