<?php

namespace App\Modules\Intelligence\Jobs;

use App\Models\IntelligenceReport;
use App\Models\Organization;
use App\Modules\Intelligence\IntelligenceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Freezes the evidence pack on the report so all components of one report use identical context. */
class BuildBusinessContextJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $reportId) {}

    public function handle(IntelligenceService $service, TenantContext $tenant): void
    {
        $report = IntelligenceReport::withoutGlobalScopes()->find($this->reportId);
        if (! $report || in_array($report->status, ['cancelled', 'completed', 'failed'], true)) {
            return;
        }
        $tenant->runAs(Organization::query()->findOrFail($report->organization_id), function () use ($service, $report) {
            if ($report->status === 'pending') {
                $report->forceFill(['status' => 'running', 'started_at' => now()])->save();
            }
            $service->contextFor($report);
        });
    }
}
