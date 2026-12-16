<?php

namespace App\Http\Controllers\Businesses;

use App\Http\Controllers\Controller;
use App\Http\Requests\Businesses\StoreCompetitorRequest;
use App\Models\Business;
use App\Models\Competitor;
use App\Modules\Audit\AuditLogger;
use App\Modules\Businesses\BusinessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompetitorController extends Controller
{
    public function store(StoreCompetitorRequest $request, Business $business, BusinessService $businesses): RedirectResponse
    {
        $businesses->addCompetitor($business, $request->validated('name'), $request->validated('website_url'));

        return back()->with('status', __('businesses.competitor_added'));
    }

    public function destroy(Business $business, Competitor $competitor, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($competitor->business_id === $business->getKey(), 404);

        $audit->log('business.competitor_removed', $business, ['competitor' => $competitor->name]);
        $competitor->delete();

        return back()->with('status', __('businesses.competitor_removed'));
    }

    public function accept(Business $business, Competitor $competitor, BusinessService $businesses): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($competitor->business_id === $business->getKey(), 404);

        $businesses->acceptCompetitor($competitor);

        return back()->with('status', __('businesses.competitor_added'));
    }

    public function dismiss(Business $business, Competitor $competitor, BusinessService $businesses): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($competitor->business_id === $business->getKey(), 404);

        $businesses->dismissCompetitor($competitor);

        return back()->with('status', __('scans.competitors.dismissed'));
    }

    public function monitoring(Request $request, Business $business, Competitor $competitor, BusinessService $businesses): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($competitor->business_id === $business->getKey(), 404);

        $businesses->setCompetitorMonitoring($competitor, $request->boolean('enabled'));

        return back()->with('status', __('competitors.monitoring_updated'));
    }
}
