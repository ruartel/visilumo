<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class CalculateBusinessScoreJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::CalculateScore;
    }
}
