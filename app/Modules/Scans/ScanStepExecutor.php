<?php

namespace App\Modules\Scans;

use App\Enums\ScanStatus;
use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Models\Business;
use App\Models\Scan;
use App\Models\ScanStep;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\UsageContext;
use App\Modules\Scans\Jobs\ScanStepJob;
use App\Modules\Scans\Steps\StepSkipped;
use App\Modules\Settings\SystemSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one step of one scan as the scan's organization (TenantContext) with usage attribution.
 *
 * - Idempotent: finished steps are not re-run; a step row is claimed atomically so two workers never run it.
 * - Optional steps never fail the scan: errors are stored on the step (exception class only, never messages,
 *   which may contain URLs or keys) and the chain continues.
 * - Transient provider errors release the job back to the queue with backoff until tries are exhausted.
 * - No database transaction is open while a step calls providers.
 */
class ScanStepExecutor
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly UsageContext $usage,
        private readonly ScanStepRegistry $registry,
    ) {}

    public function execute(int $scanId, ScanStepKey $key, ?ScanStepJob $job = null): void
    {
        app(SystemSettings::class)->applyConfigOverrides();
        $scan = Scan::withoutGlobalScopes()->with('organization')->find($scanId);
        if (! $scan || ! $scan->organization) {
            return;
        }

        $this->tenant->runAs($scan->organization, fn () => $this->usage->runFor(
            $scan->organization_id,
            $scan->getKey(),
            fn () => $this->run($scan, $key, $job),
            $scan->business_id,
            $scan->requested_by,
        ));
    }

    private function run(Scan $scan, ScanStepKey $key, ?ScanStepJob $job): void
    {
        $step = ScanStep::query()->where('scan_id', $scan->getKey())->where('step', $key->value)->first();
        if (! $step || $step->status->isFinished()) {
            return;
        }

        if (! $scan->fresh()->status->isActive()) {
            $step->forceFill(['status' => ScanStepStatus::Skipped, 'reason' => 'scan_stopped'])->save();

            return;
        }

        $business = Business::query()->find($scan->business_id);
        if (! $business) {
            $step->forceFill(['status' => ScanStepStatus::Failed, 'reason' => 'business_missing'])->save();

            return;
        }

        // Atomic claim: pending (or a running step abandoned by a crashed worker) → running.
        $claimed = ScanStep::query()->whereKey($step->getKey())
            ->where(fn ($q) => $q->where('status', ScanStepStatus::Pending->value)
                ->orWhere(fn ($q) => $q->where('status', ScanStepStatus::Running->value)->where('updated_at', '<', now()->subMinutes(20))))
            ->update([
                'status' => ScanStepStatus::Running->value,
                'attempts' => $step->attempts + 1,
                'started_at' => now(),
                'reason' => null,
                'error' => null,
                'updated_at' => now(),
            ]);
        if ($claimed === 0) {
            return;
        }
        $step->refresh();

        $scan->forceFill([
            'status' => ScanStatus::Running,
            'current_step' => $key->value,
            'started_at' => $scan->started_at ?? now(),
            'batch_id' => $job?->batchId ?? $scan->batch_id,
        ])->save();

        $started = hrtime(true);
        try {
            $summary = $this->registry->handler($key)->handle($scan, $business);
            $step->forceFill(['status' => ScanStepStatus::Completed, 'summary' => $summary ?: null]);
        } catch (StepSkipped $e) {
            $step->forceFill(['status' => ScanStepStatus::Skipped, 'reason' => $e->reason, 'summary' => $e->summary ?: null]);
        } catch (ApiCallBlocked $e) {
            $step->forceFill(['status' => ScanStepStatus::Skipped, 'reason' => 'api_'.$e->reason]);
        } catch (ProviderNotConfigured) {
            $step->forceFill(['status' => ScanStepStatus::Skipped, 'reason' => 'provider_not_configured']);
        } catch (TransientProviderError $e) {
            if ($job && $job->attempts() < $job->tries()) {
                $step->forceFill(['status' => ScanStepStatus::Pending, 'reason' => 'retrying'])->save();
                $backoff = (array) config('visilumo.scans.step_backoff_seconds', [30, 120, 300]);
                $job->release((int) ($backoff[$job->attempts() - 1] ?? end($backoff)));

                return;
            }
            $step->forceFill(['status' => ScanStepStatus::Failed, 'reason' => 'provider_unavailable', 'error' => class_basename($e)]);
        } catch (ProviderRequestFailed $e) {
            Log::warning('Scan step provider failure', ['scan_id' => $scan->getKey(), 'step' => $key->value, 'provider' => $e->provider, 'code' => $e->detailedCode()]);
            $step->forceFill(['status' => ScanStepStatus::Failed, 'reason' => 'provider_error', 'error' => mb_substr($e->detailedCode(), 0, 64)]);
        } catch (Throwable $e) {
            report($e);
            Log::warning('Scan step failed', ['scan_id' => $scan->getKey(), 'step' => $key->value, 'exception' => $e::class]);
            $step->forceFill(['status' => ScanStepStatus::Failed, 'reason' => 'error', 'error' => class_basename($e)]);
        }

        $step->forceFill([
            'finished_at' => now(),
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ])->save();

        $this->updateProgress($scan);
    }

    /** Real progress: share of finished steps. */
    private function updateProgress(Scan $scan): void
    {
        $steps = ScanStep::query()->where('scan_id', $scan->getKey())->get(['status']);
        $finished = $steps->filter(fn (ScanStep $s) => $s->status->isFinished())->count();

        Scan::withoutGlobalScopes()->whereKey($scan->getKey())->update([
            'progress' => (int) floor(100 * $finished / max(1, $steps->count())),
            'updated_at' => now(),
        ]);
    }
}
