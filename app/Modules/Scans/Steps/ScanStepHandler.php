<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;

/**
 * One unit of scan work. Handlers must be idempotent: a step may be re-run after a transient failure or
 * a recovery, so never duplicate rows or quota. Read limits from $scan->scope (resolved at start).
 */
interface ScanStepHandler
{
    public function key(): ScanStepKey;

    /**
     * @return array<string, mixed> summary stored on the scan step (no provider content, no personal data)
     *
     * @throws StepSkipped
     */
    public function handle(Scan $scan, Business $business): array;

    /**
     * Provider operations this step will call, for budget estimation: [provider key, operation, count].
     *
     * @param  array<string, mixed>  $scope
     * @return list<array{0: string, 1: string, 2: int}>
     */
    public function plannedCalls(Business $business, array $scope): array;
}
