<?php

declare(strict_types=1);

namespace App\Models\Traits;

trait UserNotificationBehavior
{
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
