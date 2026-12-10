<?php

namespace App\Http\Middleware;

use App\Enums\AppLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Resolves the UI locale: authenticated user's preference > session > app default (Hebrew). */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $candidate = $request->user()?->locale
            ?? ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? config('app.locale');

        $locale = AppLocale::tryFrom((string) $candidate) ?? AppLocale::Hebrew;

        app()->setLocale($locale->value);
        View::share('textDirection', $locale->direction());

        return $next($request);
    }
}
