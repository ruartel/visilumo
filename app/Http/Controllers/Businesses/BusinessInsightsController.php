<?php

namespace App\Http\Controllers\Businesses;

use App\Enums\CompetitorStatus;
use App\Enums\ScanStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Scan;
use Illuminate\View\View;

/** Read-only dashboard pages built from the latest scan with results. */
class BusinessInsightsController extends Controller
{
    public function search(Business $business): View
    {
        $this->authorize('view', $business);
        $scan = $this->latestScan($business);

        return view('businesses.search', [
            'business' => $business,
            'scan' => $scan,
            'queries' => $scan?->searchQueries()->with(['results' => fn ($q) => $q->orderBy('result_type')->orderBy('position')])->orderBy('keyword')->get() ?? collect(),
        ]);
    }

    public function website(Business $business): View
    {
        $this->authorize('view', $business);
        $scan = $this->latestScan($business);

        return view('businesses.website', [
            'business' => $business,
            'scan' => $scan,
            'audit' => $scan?->websiteAudit()->with(['checks', 'pages' => fn ($q) => $q->orderBy('depth')->orderBy('id')])->first(),
            'performance' => $scan?->performanceAudits()->whereNull('competitor_id')->get()->keyBy('strategy') ?? collect(),
        ]);
    }

    public function competitors(Business $business): View
    {
        $this->authorize('view', $business);
        $scan = $this->latestScan($business);

        $own = null;
        if ($scan) {
            $results = $scan->results()->where('subject', 'business')->get()->keyBy('metric');
            $value = fn (string $m) => $results->get($m)?->availability?->value === 'available' ? $results->get($m)->value : null;
            $audit = $scan->websiteAudit()->first();
            $own = [
                'rating' => $value('reputation.rating'),
                'reviews' => $value('reputation.review_count'),
                'search' => $value('search.organic_top10'),
                'keywords' => $value('search.keywords_checked'),
                'performance' => $value('performance.mobile.score'),
                'audit' => $audit?->overallScore(),
                'completeness' => null,
            ];
        }

        return view('businesses.competitors', [
            'business' => $business,
            'scan' => $scan,
            'own' => $own,
            'confirmed' => $business->competitors()->where('status', CompetitorStatus::Active->value)->orderByDesc('relevance_score')->orderBy('name')->get(),
            'suggested' => $business->competitors()->where('status', CompetitorStatus::Suggested->value)->orderByDesc('relevance_score')->get(),
            'snapshots' => $scan ? $scan->competitorSnapshots()->get()->keyBy('competitor_id') : collect(),
        ]);
    }

    public static function latestScan(Business $business): ?Scan
    {
        return $business->scans()
            ->whereIn('status', [ScanStatus::Completed->value, ScanStatus::PartiallyCompleted->value])
            ->latest('id')
            ->first();
    }
}
