<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Business;
use App\Modules\Billing\EntitlementService;
use App\Support\Tenancy\TenantContext;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(TenantContext $tenant, EntitlementService $entitlements): View
    {
        $organization = $tenant->get();

        return view('dashboard', [
            'organization' => $organization,
            'plan' => $entitlements->planFor($organization),
            'businesses' => Business::query()->with('primaryLocation')->withCount(['keywords', 'competitors'])->latest()->limit(6)->get(),
            'businessCount' => Business::query()->count(),
            'businessLimit' => $entitlements->limit($organization, Feature::MaxBusinesses),
            'scansUsed' => $entitlements->usage($organization, Feature::MonthlyScans),
            'scansLimit' => $entitlements->limit($organization, Feature::MonthlyScans),
            'memberCount' => $organization->members()->count(),
        ]);
    }
}
