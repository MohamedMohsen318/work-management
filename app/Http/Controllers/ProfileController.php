<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Services\Administration\UserService;
use App\Services\Reports\EmployeeWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request, EmployeeWork $work): View
    {
        $user = $request->user()->load('team');

        return view('profile.edit', ['user' => $user, 'work' => $user->role->canWork() ? $work->for($user) : null]);
    }

    public function update(UpdateProfileRequest $request, UserService $users): RedirectResponse
    {
        $users->updateProfile($request->user(), $request->validated());
        $request->session()->put('locale', $request->validated('locale'));

        return redirect()->route('profile.edit')->with('success', __('ui.flash.saved'));
    }
}
