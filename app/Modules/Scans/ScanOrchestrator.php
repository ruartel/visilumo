<?php

namespace App\Modules\Scans;

use App\Enums\ScanStatus;
use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Models\Scan;
use App\Models\ScanStep;
use App\Modules\Scans\Jobs\FinalizeScanJob;
use App\Modules\Scans\Jobs\ScanStepJob;
use Illuminate\Support\Facades\Bus;

/**
 * Turns a scan's pending steps into a queued job chain:
 *
 *   discover → details → [search | website audit | PageSpeed] (batch, in parallel) → competitors →
 *   competitor metrics → normalize → score → finalize
 *
 * Steps are idempotent and claim their row atomically, so a re-dispatch (retry, recovery) only runs
 * unfinished work. FinalizeScanJob always runs last, also when the chain is interrupted.
 */
class ScanOrchestrator
{
    public function dispatch(Scan $scan): void
    {
        $pending = ScanStep::withoutGlobalScopes()
            ->where('scan_id', $scan->getKey())
            ->whereIn('status', [ScanStepStatus::Pending->value, ScanStepStatus::Running->value])
            ->orderBy('position')
            ->get()
            ->map(fn (ScanStep $s) => $s->step)
            ->all();

        $chain = [];
        $parallel = [];
        foreach ($pending as $step) {
            if ($step === ScanStepKey::Finalize) {
                continue;
            }
            if ($step->isParallel()) {
                $parallel[] = ScanStepJob::for($step, $scan->getKey());

                continue;
            }
            if ($parallel !== []) {
                $chain[] = $this->batch($scan, $parallel);
                $parallel = [];
            }
            $chain[] = ScanStepJob::for($step, $scan->getKey());
        }
        if ($parallel !== []) {
            $chain[] = $this->batch($scan, $parallel);
        }
        $chain[] = new FinalizeScanJob($scan->getKey());

        Scan::withoutGlobalScopes()->whereKey($scan->getKey())
            ->where('status', ScanStatus::Pending->value)
            ->update(['status' => ScanStatus::Queued->value, 'updated_at' => now()]);

        $scanId = $scan->getKey();
        Bus::chain($chain)
            ->catch(fn () => FinalizeScanJob::dispatch($scanId))
            ->dispatch();
    }

    /** @param list<ScanStepJob> $jobs */
    private function batch(Scan $scan, array $jobs): mixed
    {
        return count($jobs) === 1
            ? $jobs[0]
            : Bus::batch($jobs)->name('scan:'.$scan->getKey().':collect')->allowFailures();
    }
}
