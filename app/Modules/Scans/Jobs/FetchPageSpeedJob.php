<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class FetchPageSpeedJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::FetchPageSpeed;
    }
}
