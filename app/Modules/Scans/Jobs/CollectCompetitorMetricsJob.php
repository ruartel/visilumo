<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class CollectCompetitorMetricsJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::CollectCompetitorMetrics;
    }
}
