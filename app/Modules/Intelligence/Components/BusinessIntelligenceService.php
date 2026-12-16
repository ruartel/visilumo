<?php

namespace App\Modules\Intelligence\Components;

use App\Enums\AiTaskType;
use App\Enums\InsightKind;
use App\Models\IntelligenceFinding;
use App\Models\IntelligenceReport;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Intelligence\Data\BusinessContext;
use Illuminate\Support\Facades\DB;

/**
 * Executive summary and evidence-linked insights (strengths, weaknesses, problems, opportunities...).
 * Every insight keeps its kind (verified / interpretation / estimate / hypothesis / missing / recommendation)
 * and the evidence ids it cites. It explains the deterministic Visilumo score; it never changes it.
 */
class BusinessIntelligenceService implements IntelligenceComponent
{
    use ComponentHelpers;

    public const SECTIONS = ['strengths', 'weaknesses', 'problems', 'competitive_advantages', 'competitive_disadvantages', 'growth_opportunities',
        'reputation_insights', 'website_opportunities', 'search_opportunities', 'priorities', 'missing_information'];

    public function __construct(private readonly AiManager $ai) {}

    public function run(IntelligenceReport $report, BusinessContext $context): array
    {
        $task = $report->depth === 'full' ? AiTaskType::BusinessIntelligence : AiTaskType::BusinessSummary;
        $result = $this->ai->run(new AiTaskRequest(
            task: $task,
            business: $this->business($report),
            user: $this->requester($report),
            scanId: $report->scan_id,
            context: $context->data,
            locale: $report->locale,
            evidenceIds: $context->evidenceIds(),
        ));

        $out = $result->output;
        $count = 0;
        DB::transaction(function () use ($report, $out, &$count) {
            IntelligenceFinding::withoutGlobalScopes()->where('organization_id', $report->organization_id)
                ->where('business_intelligence_report_id', $report->getKey())->delete();
            foreach (self::SECTIONS as $section) {
                foreach (array_values((array) ($out[$section] ?? [])) as $i => $item) {
                    $finding = new IntelligenceFinding;
                    $finding->forceFill([
                        'organization_id' => $report->organization_id,
                        'business_intelligence_report_id' => $report->getKey(),
                        'business_id' => $report->business_id,
                        'section' => $section,
                        'kind' => $section === 'missing_information' ? InsightKind::Missing->value : ($item['kind'] ?? InsightKind::Interpretation->value),
                        'title' => mb_substr((string) $item['title'], 0, 200),
                        'body' => $item['detail'] ?? null,
                        'evidence_ids' => $this->cleanIds((array) ($item['evidence_ids'] ?? [])),
                        'confidence' => $item['confidence'] ?? null,
                        'position' => $i,
                    ])->save();
                    $count++;
                }
            }
            $report->forceFill([
                'summary' => $out['executive_summary'] ?? null,
                'sections' => array_intersect_key($out, array_flip(self::SECTIONS)),
            ])->save();
        });

        $report->forceFill([
            'ai_execution_id' => $result->execution->getKey(),
            'provider' => $result->execution->provider,
            'model' => $result->execution->model,
            'prompt_version_id' => $result->execution->ai_prompt_version_id,
        ])->save();

        return $this->meta($result, ['insights' => $count]);
    }
}
