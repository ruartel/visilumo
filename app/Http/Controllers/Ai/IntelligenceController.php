<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Businesses\BusinessInsightsController;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\IntelligenceReport;
use App\Modules\Ai\AiSettings;
use App\Modules\Intelligence\IntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** AI Overview: the latest intelligence report. Viewing never generates anything. */
class IntelligenceController extends Controller
{
    use HandlesAiErrors;

    public function show(Request $request, Business $business, AiSettings $settings): View
    {
        $this->authorize('view', $business);
        $reports = $business->intelligenceReports()->latest('id')->limit(10)->get(['id', 'status', 'version', 'depth', 'locale', 'created_at', 'generated_at']);
        $selected = $request->integer('report') ?: $reports->first()?->id;
        $report = $selected
            ? $business->intelligenceReports()->whereKey($selected)->with(['findings' => fn ($q) => $q->orderBy('section')->orderBy('position'), 'competitorAnalysis', 'reputationAnalysis', 'opportunities'])->first()
            : null;

        return view('ai.overview', [
            'business' => $business,
            'scan' => BusinessInsightsController::latestScan($business),
            'report' => $report,
            'reports' => $reports,
            'aiAvailable' => ! $settings->killSwitchEnabled() && $settings->featureEnabled('intelligence'),
        ]);
    }

    public function store(Request $request, Business $business, IntelligenceService $service): RedirectResponse
    {
        $this->authorize('useAi', $business);
        $locale = in_array($request->input('locale'), ['he', 'en'], true) ? $request->input('locale') : app()->getLocale();

        return $this->attempt(
            fn () => $service->request($business, $request->user(), $locale),
            fn (IntelligenceReport $report) => redirect()->route('businesses.ai.show', [$business, 'report' => $report->id])
                ->with('status', $report->wasRecentlyCreated ? __('ai.overview.requested') : __('ai.overview.reused')),
        );
    }
}
