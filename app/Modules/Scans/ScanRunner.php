<?php

namespace App\Modules\Scans;

use App\Enums\ScanStatus;
use App\Enums\ScanStepStatus;
use App\Models\Business;
use App\Models\Scan;
use App\Models\ScanStep;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\UsageContext;
use App\Modules\Scans\Steps\StepSkipped;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Executes the pending steps of a scan in order, as the scan's organization.
 * Step state is persisted after every step, so a retried job resumes where it stopped.
 */
class ScanRunner
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly UsageContext $usage,
        private readonly ScanStepRegistry $registry,
        private readonly ScanService $scans,
    ) {}

    /** @throws TransientProviderError when a provider asks to retry later (the job retries with backoff) */
    public function run(int $scanId): void
    {
        $scan = Scan::withoutGlobalScopes()->with('organization')->find($scanId);
        if (! $scan || ! $scan->status->isActive()) {
            return;
        }

        $this->tenant->runAs($scan->organization, fn () => $this->usage->runFor(
            $scan->organization_id,
            $scan->getKey(),
            fn () => $this->execute($scan),
        ));
    }

    private function execute(Scan $scan): void
    {
        $business = Business::query()->find($scan->business_id);
        if (! $business) {
            $this->scans->finish($scan, ScanStatus::Failed, 'business_missing');

            return;
        }

        $scan->forceFill([
            'status' => ScanStatus::Running,
            'started_at' => $scan->started_at ?? now(),
            'attempts' => $scan->attempts + 1,
        ])->save();

        $steps = $scan->steps()->get();
        $total = max(1, $steps->count());

        foreach ($steps as $step) {
            if ($step->status->isFinished()) {
                continue;
            }

            // Cancelled from the admin panel while running: stop between steps.
            if ($scan->fresh()->status === ScanStatus::Cancelled) {
                return;
            }

            $this->runStep($scan, $business, $step);
            $business->refresh();

            $finished = $scan->steps()->get()->filter(fn (ScanStep $s) => $s->status->isFinished())->count();
            $scan->forceFill(['progress' => (int) floor(100 * $finished / $total)])->save();
        }

        $this->scans->finish($scan->refresh());
    }

    private function runStep(Scan $scan, Business $business, ScanStep $step): void
    {
        $step->forceFill([
            'status' => ScanStepStatus::Running,
            'attempts' => $step->attempts + 1,
            'started_at' => now(),
            'reason' => null,
            'error' => null,
        ])->save();

        try {
            $summary = $this->registry->handler($step->step)->handle($scan, $business);
            $step->forceFill(['status' => ScanStepStatus::Completed, 'summary' => $summary]);
        } catch (StepSkipped $e) {
            $step->forceFill(['status' => ScanStepStatus::Skipped, 'reason' => $e->reason, 'summary' => $e->summary ?: null]);
        } catch (ApiCallBlocked) {
            $step->forceFill(['status' => ScanStepStatus::Skipped, 'reason' => 'api_blocked']);
        } catch (TransientProviderError $e) {
            $step->forceFill(['status' => ScanStepStatus::Pending, 'reason' => 'retrying'])->save();
            throw $e;
        } catch (Throwable $e) {
            report($e);
            Log::warning('Scan step failed', ['scan_id' => $scan->getKey(), 'step' => $step->step->value, 'exception' => $e::class]);
            // Store only the exception class: messages from providers may contain URLs or keys.
            $step->forceFill(['status' => ScanStepStatus::Failed, 'reason' => 'error', 'error' => class_basename($e)]);
        }

        $step->forceFill(['finished_at' => now()])->save();
    }
}
