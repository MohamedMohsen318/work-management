<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\LookupService;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(LookupService $lookups): View
    {
        return view('auth.register', ['teams' => $lookups->teams()]);
    }

    public function store(RegisterRequest $request, UserService $users): RedirectResponse
    {
        $user = $users->register($request->validated(), App::getLocale());

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('overview')->with('success', __('ui.flash.welcome', ['name' => $user->name]));
    }
}
