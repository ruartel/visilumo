<?php

use App\Http\Middleware\ResolveCurrentOrganization;
use App\Http\Middleware\SetLocale;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class]);
        $middleware->alias(['tenant' => ResolveCurrentOrganization::class]);
        // Tenant must be resolved before route model binding so bound models are tenant-scoped (404 across tenants).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveCurrentOrganization::class);
        // Payment webhooks are authenticated by provider signatures, not CSRF tokens.
        $middleware->preventRequestForgery(except: ['webhooks/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (FeatureLimitExceeded $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 403);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });
    })->create();
