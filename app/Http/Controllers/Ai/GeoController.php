<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\GeoQueryRequest;
use App\Models\Business;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Modules\Ai\AiSettings;
use App\Modules\Geo\GeoQueryService;
use App\Modules\Geo\GeoRunService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** GEO dashboard: questions, runs and the AI Visibility Score. */
class GeoController extends Controller
{
    use HandlesAiErrors;

    public function index(Business $business, GeoQueryService $queries, GeoRunService $runs, AiSettings $settings): View
    {
        $this->authorize('view', $business);
        $latest = $business->geoRuns()->latest('id')->first();
        $score = $business->geoScores()->latest('computed_at')->first();
        $history = $score
            ? $business->geoScores()->where('comparability_key', $score->comparability_key)->latest('computed_at')->limit(6)->get()->reverse()->values()
            : collect();

        return view('ai.geo.index', [
            'business' => $business,
            'queries' => $business->geoQueries()->orderByDesc('is_active')->orderBy('id')->get(),
            'activeLimit' => $queries->activeLimit($business),
            'activeCount' => $queries->activeCount($business),
            'latestRun' => $latest,
            'runs' => $business->geoRuns()->latest('id')->limit(10)->get(),
            'score' => $score,
            'history' => $history,
            'plannedRequests' => $runs->plannedRequests($business),
            'geoAvailable' => ! $settings->killSwitchEnabled() && $settings->featureEnabled('geo'),
        ]);
    }

    public function suggest(Request $request, Business $business, GeoQueryService $queries): RedirectResponse
    {
        $this->authorize('update', $business);
        $created = $queries->addSuggestions($business, $request->user(), app()->getLocale());

        return back()->with('status', trans_choice('geo.suggested', $created, ['count' => $created]));
    }

    public function storeQuery(GeoQueryRequest $request, Business $business, GeoQueryService $queries): RedirectResponse
    {
        return $this->attempt(fn () => $queries->create($business, $request->user(), $request->validated()), fn () => back()->with('status', __('geo.query_saved')));
    }

    public function updateQuery(GeoQueryRequest $request, Business $business, GeoQuery $query, GeoQueryService $queries): RedirectResponse
    {
        abort_unless($query->business_id === $business->getKey(), 404);

        return $this->attempt(fn () => $queries->update($query, $request->user(), $request->validated()), fn () => back()->with('status', __('geo.query_saved')));
    }

    public function toggleQuery(Request $request, Business $business, GeoQuery $query, GeoQueryService $queries): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($query->business_id === $business->getKey(), 404);

        return $this->attempt(fn () => $queries->setActive($query, $request->user(), $request->boolean('active')));
    }

    public function destroyQuery(Request $request, Business $business, GeoQuery $query, GeoQueryService $queries): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($query->business_id === $business->getKey(), 404);
        $queries->delete($query, $request->user());

        return back()->with('status', __('geo.query_deleted'));
    }

    public function storeRun(Request $request, Business $business, GeoRunService $runs): RedirectResponse
    {
        $this->authorize('useAi', $business);

        return $this->attempt(
            fn () => $runs->start($business, $request->user()),
            fn (GeoRun $run) => redirect()->route('businesses.geo.runs.show', [$business, $run])->with('status', __('geo.run_started')),
        );
    }

    public function showRun(Business $business, GeoRun $run): View
    {
        $this->authorize('view', $business);
        abort_unless($run->business_id === $business->getKey(), 404);

        return view('ai.geo.run', [
            'business' => $business,
            'run' => $run,
            'score' => $run->score()->first(),
            'responses' => $run->responses()->with('mentions')->orderBy('geo_query_id')->orderBy('provider')->orderBy('sample_index')->get(),
        ]);
    }

    public function cancelRun(Request $request, Business $business, GeoRun $run, GeoRunService $runs): RedirectResponse
    {
        $this->authorize('useAi', $business);
        abort_unless($run->business_id === $business->getKey(), 404);
        $runs->cancel($run, $request->user());

        return back()->with('status', __('geo.run_cancelled'));
    }
}
