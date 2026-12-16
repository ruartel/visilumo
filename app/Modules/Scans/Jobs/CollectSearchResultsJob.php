<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class CollectSearchResultsJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::CollectSearchResults;
    }
}
