<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait SprintVisibility
{
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();
        if ($user instanceof User) {
            $query->visibleTo($user);
        }

        return $query->first();
    }

    public function canBeSeenBy(User $user): bool
    {
        if ($user->role === UserRole::Owner) {
            return true;
        }

        return $user->team_id !== null && (int) $this->team_id === (int) $user->team_id || (int) $this->created_by === (int) $user->id;
    }
}
