<?php

namespace App\Modules\Intelligence\Components;

use App\Models\Business;
use App\Models\IntelligenceReport;
use App\Models\User;
use App\Modules\Ai\Data\AiResult;

trait ComponentHelpers
{
    protected function business(IntelligenceReport $report): Business
    {
        return Business::withoutGlobalScopes()->where('organization_id', $report->organization_id)->findOrFail($report->business_id);
    }

    protected function requester(IntelligenceReport $report): ?User
    {
        return $report->requested_by ? User::query()->find($report->requested_by) : null;
    }

    /** @return array<string, mixed> */
    protected function meta(AiResult $result, array $extra = []): array
    {
        return [
            'provider' => $result->execution->provider,
            'model' => $result->execution->model,
            'execution_id' => $result->execution->getKey(),
            'reused' => $result->reused,
            'cost_micros' => $result->reused ? 0 : (int) $result->execution->cost_micros,
            'simulated' => $result->provenance->value === 'simulated',
        ] + $extra;
    }

    /** @param list<string> $ids @return list<string> */
    protected function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, 'is_string')));
    }
}
