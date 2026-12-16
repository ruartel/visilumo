<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Competitors\CompetitorDiscoveryService;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;

class DiscoverCompetitorsStep implements ScanStepHandler
{
    public function __construct(
        private readonly CompetitorDiscoveryService $discovery,
        private readonly BusinessDataProviderInterface $listings,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::DiscoverCompetitors;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return ($scope['competitors'] ?? false) && $business->category ? [[$this->listings->key(), 'business.find', 1]] : [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $scan->scopeValue('competitors', false)) {
            throw new StepSkipped('not_in_plan');
        }

        if ($scan->discoveredCompetitors()->exists()) {
            return ['suggested' => $scan->discoveredCompetitors()->count()];
        }

        return $this->discovery->discover($scan, $business);
    }
}
