<?php

namespace App\Modules\Intelligence\Components;

use App\Models\IntelligenceReport;
use App\Models\Scan;
use App\Modules\Intelligence\Data\BusinessContext;
use App\Modules\Recommendations\RecommendationService;

/** Rule recommendations (free, deterministic) plus validated AI recommendations when the plan includes them. */
class RecommendationComponent implements IntelligenceComponent
{
    use ComponentHelpers;

    public function __construct(private readonly RecommendationService $recommendations) {}

    public function run(IntelligenceReport $report, BusinessContext $context): array
    {
        $business = $this->business($report);
        $rule = 0;
        if ($report->scan_id && ($scan = Scan::withoutGlobalScopes()->where('organization_id', $report->organization_id)->find($report->scan_id))) {
            $rule = $this->recommendations->syncFromScan($business, $scan, $report);
        }
        $ai = $this->recommendations->generateAi($report, $context, $this->requester($report));

        return ['rule' => $rule, 'ai' => $ai];
    }
}
