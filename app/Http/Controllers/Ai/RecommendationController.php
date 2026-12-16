<?php

namespace App\Http\Controllers\Ai;

use App\Enums\RecommendationStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Recommendation;
use App\Modules\Recommendations\RecommendationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecommendationController extends Controller
{
    public function index(Request $request, Business $business, RecommendationService $service): View
    {
        $this->authorize('view', $business);
        $closed = $business->recommendations()->whereIn('status', [RecommendationStatus::Resolved->value, RecommendationStatus::Dismissed->value, RecommendationStatus::NotApplicable->value])
            ->latest('updated_at')->limit(20)->get();

        return view('ai.recommendations', [
            'business' => $business,
            'recommendations' => $service->visible($business),
            'hidden' => $service->hiddenCount($business),
            'closed' => $closed,
        ]);
    }

    public function update(Request $request, Business $business, Recommendation $recommendation, RecommendationService $service): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($recommendation->business_id === $business->getKey(), 404);
        $data = $request->validate(['status' => ['required', Rule::in([
            RecommendationStatus::Dismissed->value, RecommendationStatus::NotApplicable->value, RecommendationStatus::Recurring->value, RecommendationStatus::Resolved->value,
        ])]]);
        $service->setStatus($recommendation, RecommendationStatus::from($data['status']), $request->user());

        return back()->with('status', __('ai.recommendations.updated'));
    }
}
