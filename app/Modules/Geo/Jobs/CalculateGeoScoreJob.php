<?php

namespace App\Modules\Geo\Jobs;

use App\Models\GeoRun;
use App\Models\Organization;
use App\Modules\Geo\GeoRunService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs after every request of a GEO run has finished (success or failure): status, refund, score. */
class CalculateGeoScoreJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $runId) {}

    public function handle(GeoRunService $runs, TenantContext $tenant): void
    {
        $run = GeoRun::withoutGlobalScopes()->find($this->runId);
        if (! $run) {
            return;
        }
        $tenant->runAs(Organization::query()->findOrFail($run->organization_id), fn () => $runs->finish($run));
    }
}
