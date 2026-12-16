<?php

namespace App\Console\Commands;

use App\Modules\Scans\ScheduledScanService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scans:schedule {--limit=50 : Maximum scans to start in this run}')]
#[Description('Start scheduled scans for businesses that are due (plan frequency and business preference)')]
class ScheduleScans extends Command
{
    public function handle(ScheduledScanService $scheduler): int
    {
        $result = $scheduler->runDue((int) $this->option('limit'));
        $this->info("Started {$result['started']}, skipped {$result['skipped']}.");

        return self::SUCCESS;
    }
}
