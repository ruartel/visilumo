<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStepKey;
use App\Modules\Scans\ScanStepExecutor;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One scan step as a queued job. Carries only the scan id: the tenant is re-derived from the scan row
 * inside the job, so a job can never act on another organization's data.
 */
abstract class ScanStepJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public function __construct(public readonly int $scanId) {}

    abstract public function step(): ScanStepKey;

    public function tries(): int
    {
        return (int) config('visilumo.scans.step_tries', 3);
    }

    public function handle(ScanStepExecutor $executor): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $executor->execute($this->scanId, $this->step(), $this);
    }

    public static function for(ScanStepKey $step, int $scanId): self
    {
        return match ($step) {
            ScanStepKey::DiscoverBusiness => new DiscoverBusinessJob($scanId),
            ScanStepKey::FetchBusinessDetails => new FetchBusinessDetailsJob($scanId),
            ScanStepKey::CollectSearchResults => new CollectSearchResultsJob($scanId),
            ScanStepKey::AuditWebsite => new AuditWebsiteJob($scanId),
            ScanStepKey::FetchPageSpeed => new FetchPageSpeedJob($scanId),
            ScanStepKey::DiscoverCompetitors => new DiscoverCompetitorsJob($scanId),
            ScanStepKey::CollectCompetitorMetrics => new CollectCompetitorMetricsJob($scanId),
            ScanStepKey::NormalizeResults => new NormalizeScanResultsJob($scanId),
            ScanStepKey::CalculateScore => new CalculateBusinessScoreJob($scanId),
            ScanStepKey::Finalize => new FinalizeScanJob($scanId),
        };
    }
}
