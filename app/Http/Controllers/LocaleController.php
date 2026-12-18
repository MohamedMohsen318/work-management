<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function update(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, (array) config('app.available_locales')), 404);

        $request->session()->put('locale', $locale);

        $request->user()?->update(['locale' => $locale]);

        return back();
    }
}
