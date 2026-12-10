<?php

namespace App\Http\Controllers;

use App\Enums\AppLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $locale = AppLocale::tryFrom($locale) ?? abort(404);

        $request->session()->put('locale', $locale->value);
        $request->user()?->forceFill(['locale' => $locale->value])->save();

        return back();
    }
}
