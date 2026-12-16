<?php

namespace App\Modules\Intelligence\Components;

use App\Enums\AiTaskType;
use App\Models\IntelligenceReport;
use App\Models\ReputationAnalysis;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Intelligence\Data\BusinessContext;

/**
 * Review themes from the small review sample the listing provider returns. Always shows the sample size
 * and date and says the sample is not the complete review history. Response drafts are editable text for
 * the owner to copy; nothing is ever published automatically and no review is ever invented.
 */
class ReputationIntelligenceService implements IntelligenceComponent
{
    use ComponentHelpers;

    public function __construct(private readonly AiManager $ai) {}

    public function run(IntelligenceReport $report, BusinessContext $context): array
    {
        $reviews = (array) ($context->data['reviews'] ?? []);
        $items = (array) ($reviews['items'] ?? []);
        if ($items === []) {
            throw new AiException('insufficient_data');
        }
        $sample = count($items);
        $refs = array_column($items, 'id');

        $result = $this->ai->run(new AiTaskRequest(
            task: AiTaskType::ReputationAnalysis,
            business: $this->business($report),
            user: $this->requester($report),
            scanId: $report->scan_id,
            context: $context->only(['business', 'goals', 'reviews', 'business_metrics']),
            variables: ['sample_size' => $sample],
            locale: $report->locale,
            evidenceIds: $context->evidenceIds(),
        ));

        $out = $result->output;
        foreach ($out['themes'] ?? [] as $i => $theme) {
            // A theme can never claim more reviews than the sample we actually have.
            $out['themes'][$i]['review_count'] = min((int) ($theme['review_count'] ?? 0), $sample);
        }
        $out['response_drafts'] = array_values(array_filter((array) ($out['response_drafts'] ?? []), fn ($d) => in_array($d['review_ref'] ?? null, $refs, true)));

        ReputationAnalysis::withoutGlobalScopes()->where('organization_id', $report->organization_id)->where('business_intelligence_report_id', $report->getKey())->delete();
        $analysis = new ReputationAnalysis;
        $analysis->forceFill([
            'organization_id' => $report->organization_id,
            'business_id' => $report->business_id,
            'business_intelligence_report_id' => $report->getKey(),
            'scan_id' => $report->scan_id,
            'ai_execution_id' => $result->execution->getKey(),
            'status' => 'completed',
            'locale' => $report->locale,
            'content' => $out,
            'evidence_ids' => $refs,
            'sample_size' => $sample,
            'total_review_count' => is_numeric($reviews['total_count'] ?? null) ? (int) $reviews['total_count'] : null,
            'sample_collected_at' => $reviews['collected_at'] ?? null,
            'is_complete_history' => false,
            'generated_at' => now(),
        ])->save();

        return $this->meta($result, ['themes' => count($out['themes'] ?? []), 'sample_size' => $sample]);
    }
}
