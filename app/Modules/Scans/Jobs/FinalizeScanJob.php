<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;
use App\Models\Scan;
use App\Modules\Scans\ScanService;
use App\Modules\Scans\ScanStepExecutor;

/** Last job of every scan chain (and of its failure callback): derives the final status. Idempotent. */
class FinalizeScanJob extends ScanStepJob
{
    public function step(): ScanStepKey
    {
        return ScanStepKey::Finalize;
    }

    public function handle(ScanStepExecutor $executor): void
    {
        $scan = Scan::withoutGlobalScopes()->find($this->scanId);
        if ($scan && $scan->status->isActive()) {
            app(ScanService::class)->finish($scan);
        }
    }
}
