<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait ChecklistItemBehavior
{
    /** An item of a task the person cannot see does not exist for them (404). */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();
        if ($user instanceof User) {
            $query->whereHas('task', fn ($task) => $task->visibleTo($user));
        }

        return $query->first();
    }
}
