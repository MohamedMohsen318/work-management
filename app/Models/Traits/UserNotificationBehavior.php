<?php

declare(strict_types=1);

namespace App\Models\Traits;

trait UserNotificationBehavior
{
    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    public function reference(): ?string
    {
        return $this->data['reference'] ?? null;
    }
}
