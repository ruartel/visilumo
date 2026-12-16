<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\IntelligenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sets the final report status (completed / partial / failed) and gives quota back when nothing succeeded. */
class FinalizeIntelligenceReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $reportId) {}

    public function handle(IntelligenceService $service): void
    {
        $service->finalize($this->reportId);
    }
}
