<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Discovery\BusinessDiscoveryService;
use App\Modules\Discovery\Exceptions\DiscoveryUnavailable;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;

/**
 * Looks for the business listing when none is linked yet. Candidates are stored for the user to confirm;
 * nothing is linked automatically, because a wrong match would corrupt every other metric.
 */
class DiscoverBusinessStep implements ScanStepHandler
{
    public function __construct(
        private readonly BusinessDiscoveryService $discovery,
        private readonly BusinessDataProviderInterface $listings,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::DiscoverBusiness;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        if ($business->identity_provider_id) {
            return [];
        }
        $names = min((int) config('visilumo.discovery.max_name_lookups', 3), count($business->allNames()));

        return [[$this->listings->key(), 'business.find', $names]];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if ($business->identity_provider_id) {
            throw new StepSkipped('already_linked');
        }

        try {
            $candidates = $this->discovery->discover($business);
        } catch (DiscoveryUnavailable $e) {
            throw new StepSkipped('discovery_unavailable');
        }

        return [
            'candidates' => $candidates->count(),
            'best_confidence' => $candidates->first()?->confidence,
            'needs_confirmation' => $candidates->isNotEmpty(),
        ];
    }
}
