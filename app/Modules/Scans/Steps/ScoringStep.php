<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\BusinessScore;
use App\Models\Scan;
use App\Modules\Scans\Scoring\VisibilityScorer;

class ScoringStep implements ScanStepHandler
{
    public function __construct(private readonly VisibilityScorer $scorer) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::Scoring;
    }

    public function plannedCalls(Business $business): array
    {
        return [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        $result = $this->scorer->score($scan, $business);

        $scan->forceFill([
            'score' => $result->score,
            'score_breakdown' => $result->toArray(),
            'score_model_version' => $result->modelVersion,
        ])->save();

        if ($result->score === null) {
            throw new StepSkipped('not_enough_data', ['coverage' => $result->coverage]);
        }

        $history = BusinessScore::query()->firstOrNew(['scan_id' => $scan->getKey()]);
        $history->organization_id = $scan->organization_id;
        $history->fill([
            'business_id' => $business->getKey(),
            'score' => $result->score,
            'coverage' => $result->coverage,
            'components' => $result->components,
            'simulated' => $result->simulated,
            'model_version' => $result->modelVersion,
        ])->save();

        $business->forceFill(['latest_score' => $result->score])->save();

        return ['score' => $result->score, 'coverage' => $result->coverage, 'simulated' => $result->simulated];
    }
}
