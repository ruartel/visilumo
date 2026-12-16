<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;

class AuditWebsiteJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::AuditWebsite;
    }
}
