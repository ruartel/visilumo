<?php

namespace App\Modules\Intelligence\Components;

use App\Enums\AiTaskType;
use App\Models\BusinessOpportunity;
use App\Models\IntelligenceReport;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Intelligence\Data\BusinessContext;
use Illuminate\Support\Facades\DB;

/** Growth opportunities grounded in evidence (search gaps, missing pages, GEO gaps, competitor gaps...). */
class OpportunityDiscoveryService implements IntelligenceComponent
{
    use ComponentHelpers;

    public function __construct(private readonly AiManager $ai) {}

    public function run(IntelligenceReport $report, BusinessContext $context): array
    {
        $result = $this->ai->run(new AiTaskRequest(
            task: AiTaskType::OpportunityDiscovery,
            business: $this->business($report),
            user: $this->requester($report),
            scanId: $report->scan_id,
            context: $context->data,
            locale: $report->locale,
            evidenceIds: $context->evidenceIds(),
        ));

        $count = 0;
        DB::transaction(function () use ($report, $result, &$count) {
            BusinessOpportunity::withoutGlobalScopes()->where('organization_id', $report->organization_id)->where('business_intelligence_report_id', $report->getKey())->delete();
            foreach ((array) ($result->output['opportunities'] ?? []) as $item) {
                $row = new BusinessOpportunity;
                $row->forceFill([
                    'organization_id' => $report->organization_id,
                    'business_id' => $report->business_id,
                    'business_intelligence_report_id' => $report->getKey(),
                    'category' => $item['category'],
                    'title' => mb_substr((string) $item['title'], 0, 200),
                    'description' => (string) $item['description'],
                    'suggested_implementation' => $item['suggested_implementation'] ?? null,
                    'impact' => $item['impact'],
                    'effort' => $item['effort'],
                    'confidence' => $item['confidence'],
                    'goal' => $item['goal'] ?? null,
                    'evidence_ids' => $this->cleanIds((array) $item['evidence_ids']),
                    'source' => 'ai',
                ])->save();
                $count++;
            }
        });

        return $this->meta($result, ['opportunities' => $count]);
    }
}
