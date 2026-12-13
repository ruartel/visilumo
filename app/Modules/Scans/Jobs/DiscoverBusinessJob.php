<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class DiscoverBusinessJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::DiscoverBusiness;
    }
}
