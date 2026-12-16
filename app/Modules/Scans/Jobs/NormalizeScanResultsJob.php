<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class NormalizeScanResultsJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::NormalizeResults;
    }
}
