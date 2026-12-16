<?php

namespace App\Console\Commands;

use App\Models\GeoRun;
use App\Models\IntelligenceReport;
use App\Modules\Geo\GeoRunService;
use App\Modules\Intelligence\IntelligenceService;
use Illuminate\Console\Command;

/**
 * Finishes AI work whose queue chain died (worker crash, deploy): intelligence reports and GEO runs that
 * have been pending/running too long are finalized with what completed, quota for failed parts is refunded
 * and the business's active GEO lock is released.
 */
class RecoverStaleAiWork extends Command
{
    protected $signature = 'ai:recover-stale {--minutes=90}';

    protected $description = 'Finalize stuck intelligence reports and GEO runs';

    public function handle(IntelligenceService $intelligence, GeoRunService $geo): int
    {
        $cutoff = now()->subMinutes(max(15, (int) $this->option('minutes')));

        $reports = IntelligenceReport::withoutGlobalScopes()->whereIn('status', ['pending', 'running'])->where('updated_at', '<', $cutoff)->pluck('id');
        foreach ($reports as $id) {
            $intelligence->finalize($id);
        }

        $runs = GeoRun::withoutGlobalScopes()->whereIn('status', ['pending', 'running', 'cancelled'])->whereNotNull('active_lock')->where('updated_at', '<', $cutoff)->get();
        foreach ($runs as $run) {
            $geo->finish($run);
        }

        $this->line("reports: {$reports->count()}, geo runs: {$runs->count()}");

        return self::SUCCESS;
    }
}
