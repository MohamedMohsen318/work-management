<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;

class PasswordController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService
    ) {}

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        $this->profileService->updatePassword($request->user(), $request->validated('password'));
        $request->session()->regenerate();

        return to_route('profile.edit')->with('status', __('app.saved'));
    }
}
