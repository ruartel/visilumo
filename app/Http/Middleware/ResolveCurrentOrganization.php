<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the tenant for the request from the user's current organization, after
 * verifying membership. Users without an organization are sent to onboarding.
 */
class ResolveCurrentOrganization
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $organization = $user->currentOrganization;

        if (! $organization || ! $user->belongsToOrganization($organization)) {
            $organization = $user->organizations()->orderBy('organizations.id')->first();

            if (! $organization) {
                return redirect()->route('organizations.create');
            }

            $user->switchOrganization($organization);
        }

        $this->tenant->set($organization);
        View::share('currentOrganization', $organization);

        return $next($request);
    }
}
