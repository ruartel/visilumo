<?php

namespace App\Modules\Intelligence\Components;

use App\Enums\AiTaskType;
use App\Models\CompetitorAnalysis;
use App\Models\IntelligenceReport;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Intelligence\Data\BusinessContext;

/**
 * Compares the business with its confirmed competitors using only collected evidence. Competitor
 * references must be competitors of this business present in the context; anything else is dropped.
 * Missing competitor data stays missing (the prompt forbids guessing).
 */
class AiCompetitorAnalysisService implements IntelligenceComponent
{
    use ComponentHelpers;

    public function __construct(private readonly AiManager $ai) {}

    public function run(IntelligenceReport $report, BusinessContext $context): array
    {
        $competitors = (array) ($context->data['competitors'] ?? []);
        if ($competitors === []) {
            throw new AiException('insufficient_data');
        }
        $known = array_column($competitors, 'id');

        $result = $this->ai->run(new AiTaskRequest(
            task: AiTaskType::CompetitorAnalysis,
            business: $this->business($report),
            user: $this->requester($report),
            scanId: $report->scan_id,
            context: $context->only(['business', 'goals', 'scan', 'score', 'evidence', 'missing', 'findings', 'business_metrics', 'competitors']),
            locale: $report->locale,
            evidenceIds: $context->evidenceIds(),
        ));

        $out = $result->output;
        $out['competitors'] = array_values(array_filter((array) ($out['competitors'] ?? []), fn ($c) => in_array($c['competitor_ref'] ?? null, $known, true)));
        $names = array_column($competitors, 'name', 'id');
        foreach ($out['competitors'] as &$row) {
            $row['name'] = $names[$row['competitor_ref']] ?? null;
        }
        unset($row);

        $evidence = [];
        array_walk_recursive($out, function ($value, $key) use (&$evidence) {
            if (is_string($value) && preg_match('/^(m|f|c|r|g|goal|b|score)\./', $value)) {
                $evidence[] = $value;
            }
        });

        CompetitorAnalysis::withoutGlobalScopes()->where('organization_id', $report->organization_id)->where('business_intelligence_report_id', $report->getKey())->delete();
        $analysis = new CompetitorAnalysis;
        $analysis->forceFill([
            'organization_id' => $report->organization_id,
            'business_id' => $report->business_id,
            'business_intelligence_report_id' => $report->getKey(),
            'scan_id' => $report->scan_id,
            'ai_execution_id' => $result->execution->getKey(),
            'status' => 'completed',
            'locale' => $report->locale,
            'content' => $out,
            'evidence_ids' => $this->cleanIds($evidence),
            'competitors_compared' => count($out['competitors']),
            'generated_at' => now(),
        ])->save();

        return $this->meta($result, ['competitors' => count($out['competitors'])]);
    }
}
