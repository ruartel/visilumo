<?php

namespace App\Console\Commands;

use App\Modules\Scans\ScanService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scans:recover-stale')]
#[Description('Fail scans that stopped reporting progress, releasing their locks, budget and quota')]
class RecoverStaleScans extends Command
{
    public function handle(ScanService $scans): int
    {
        $count = $scans->recoverStale();
        $this->info("Recovered {$count} stale scan(s).");

        return self::SUCCESS;
    }
}
