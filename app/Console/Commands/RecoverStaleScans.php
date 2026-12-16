<?php

namespace App\Console\Commands;

use App\Modules\Scans\ScanService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scans:recover-stale')]
#[Description('Resume (once) or fail scans that stopped reporting progress, releasing their locks and quota')]
class RecoverStaleScans extends Command
{
    public function handle(ScanService $scans): int
    {
        [$resumed, $failed] = $scans->recoverStale();
        $this->info("Resumed {$resumed} and failed {$failed} stale scan(s).");

        return self::SUCCESS;
    }
}
