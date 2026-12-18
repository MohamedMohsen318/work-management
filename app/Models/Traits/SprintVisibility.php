<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
/** Who may see a sprint, and how that rule is applied to a URL and to every list, counter and lookup. */
trait SprintVisibility
{
    /**
     * A sprint outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
     * before any policy or form request runs. Without a signed-in user (console, jobs) nothing is filtered.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();
        if ($user instanceof User) {
            $query->visibleTo($user);
        }
        return $query->first();
    }

    /** Same rule as scopeVisibleTo for one loaded sprint (SprintPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->role === UserRole::Owner) {
            return true;
        }
        return $user->team_id !== null && (int) $this->team_id === (int) $user->team_id || (int) $this->created_by === (int) $user->id;
    }
}