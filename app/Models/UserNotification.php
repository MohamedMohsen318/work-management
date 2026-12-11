<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    /** @var list<string> */
    protected $fillable = ['user_id', 'type', 'title', 'body', 'data', 'read_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => NotificationType::class, 'data' => 'array', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<UserNotification>  $query
     * @return Builder<UserNotification>
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    /** Reference code (e.g. TKT-1048) of the related ticket/task, if any. */
    public function reference(): ?string
    {
        return $this->data['reference'] ?? null;
    }
}
