<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class DiscoverCompetitorsJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::DiscoverCompetitors;
    }
}
