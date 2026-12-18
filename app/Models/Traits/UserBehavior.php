<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Illuminate\Support\Str;

trait UserBehavior
{
    public function getHidden(): array
    {
        return [...parent::getHidden(), 'password', 'remember_token'];
    }

    /** Notifications and mails are rendered in the recipient's own language. */
    public function preferredLocale(): string
    {
        return $this->locale ?: config('app.locale');
    }

    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    public function canManageProjects(): bool
    {
        return $this->role->canManageProjects();
    }

    public function getInitialsAttribute(): string
    {
        return Str::of($this->name)->explode(' ')->filter()->map(fn (string $part): string => Str::upper(Str::substr($part, 0, 1)))->take(2)->implode('');
    }
}
