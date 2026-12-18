<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Services\Administration\UserService;
use App\Services\LookupService;
use App\Services\Reports\AchievementCounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request, LookupService $lookups, AchievementCounts $counts): View
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()->with('team')
            ->when($request->query('q'), fn ($q, string $t) => $q->where(fn ($i) => $i->where('name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%")->orWhere('username', 'like', "%{$t}%")))
            ->orderBy('name')->paginate(15)->withQueryString();

        return view('users.index', ['achievements' => $counts->forUsers($users->pluck('id')->all()), 'users' => $users, 'roles' => UserRole::cases(), 'teams' => $lookups->teams(), 'q' => $request->query('q')]);
    }

    public function update(UpdateUserRequest $request, User $user, UserService $users): RedirectResponse
    {
        $users->updateAccess($user, $request->validated(), $request->user());

        return back()->with('success', __('ui.flash.saved'));
    }
}
