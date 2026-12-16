<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;

/** Placeholder handler: finalization is done by FinalizeScanJob through ScanService::finish(). */
class FinalizeStep implements ScanStepHandler
{
    public function key(): ScanStepKey
    {
        return ScanStepKey::Finalize;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        return [];
    }
}
