<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;

/**
 * One unit of scan work. Handlers must be idempotent: a retried job re-runs only unfinished
 * steps, but a step may be re-run after a transient failure, so never duplicate rows or quota.
 */
interface ScanStepHandler
{
    public function key(): ScanStepKey;

    /**
     * @return array<string, mixed> summary stored on the scan step
     *
     * @throws StepSkipped
     */
    public function handle(Scan $scan, Business $business): array;

    /** Provider operations this step will call, for budget estimation: [provider key, operation, count]. */
    public function plannedCalls(Business $business): array;
}
