<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\DemoGuest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function update(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, (array) config('app.available_locales')), 404);

        $request->session()->put('locale', $locale);

        // the shared visitor account keeps its language in the session only
        $user = $request->user();

        if ($user !== null && ! DemoGuest::is($user)) {
            $user->update(['locale' => $locale]);
        }

        return back();
    }
}
