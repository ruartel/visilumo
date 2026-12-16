<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\BusinessScore;
use App\Models\Scan;
use App\Models\ScoreBreakdown;
use App\Modules\Scoring\ScoreCalculator;
use Illuminate\Support\Facades\DB;

class CalculateScoreStep implements ScanStepHandler
{
    public function __construct(private readonly ScoreCalculator $calculator) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::CalculateScore;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        $result = $this->calculator->calculate($scan);

        DB::transaction(function () use ($scan, $business, $result) {
            $score = BusinessScore::query()->firstOrNew(['scan_id' => $scan->getKey()]);
            $score->organization_id = $scan->organization_id;
            $score->fill([
                'business_id' => $business->getKey(),
                'overall' => $result->overall,
                'coverage' => $result->coverage,
                'is_partial' => $result->isPartial,
                'simulated' => $result->simulated,
                'version' => $result->version,
                'weights' => $result->weights,
                'computed_at' => now(),
            ])->save();

            $score->breakdowns()->delete();
            foreach ($result->categories as $category) {
                $row = new ScoreBreakdown([
                    'category' => $category->category,
                    'score' => $category->score,
                    'weight' => $result->weights[$category->category->value] ?? 0,
                    'coverage' => $category->coverage,
                    'inputs' => $category->inputs,
                ]);
                $row->business_score_id = $score->getKey();
                $row->organization_id = $scan->organization_id;
                $row->save();
            }

            $scan->forceFill(['score' => $result->overall, 'coverage' => $result->coverage, 'score_model_version' => $result->version])->save();
            $business->forceFill(['latest_score' => $result->overall])->save();
        });

        if ($result->overall === null) {
            throw new StepSkipped('not_enough_data', ['coverage' => $result->coverage]);
        }

        return ['score' => $result->overall, 'coverage' => $result->coverage, 'partial' => $result->isPartial];
    }
}
