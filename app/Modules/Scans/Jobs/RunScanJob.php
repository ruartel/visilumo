<?php

namespace App\Modules\Scans\Jobs;

use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Modules\Scans\ScanRunner;
use App\Modules\Scans\ScanService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Orchestrates one scan. Each dispatch (start or admin retry) is unique, and WithoutOverlapping
 * guarantees two jobs never run the same scan at the same time.
 */
class RunScanJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    /** @param int $run 0 for the initial dispatch, a timestamp for admin retries. */
    public function __construct(public readonly int $scanId, public readonly int $run = 0) {}

    public function uniqueId(): string
    {
        return 'scan:'.$this->scanId.':'.$this->run;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('scan:'.$this->scanId))->releaseAfter(60)->expireAfter($this->timeout + 60)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(ScanRunner $runner): void
    {
        $runner->run($this->scanId);
    }

    public function failed(?Throwable $exception): void
    {
        $scan = Scan::withoutGlobalScopes()->find($this->scanId);
        if ($scan && $scan->status->isActive()) {
            app(ScanService::class)->finish($scan, ScanStatus::Failed, 'job_failed');
        }
    }
}
