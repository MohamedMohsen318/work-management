<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Support\DemoGuest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        // the demo visitor's password is not resettable; the answer stays the same
        if (! DemoGuest::isEmail($request->input('email'))) {
            Password::sendResetLink($request->only('email'));
        }

        // Always the same answer: never reveal whether an e-mail address has an account.
        return back()->with('status', __('passwords.sent'));
    }
}
