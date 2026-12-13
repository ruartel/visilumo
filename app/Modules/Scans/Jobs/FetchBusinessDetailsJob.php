<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class FetchBusinessDetailsJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::FetchBusinessDetails;
    }
}
