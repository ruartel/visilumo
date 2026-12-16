<?php

namespace App\Modules\Intelligence\Components;

use App\Models\IntelligenceReport;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Intelligence\Data\BusinessContext;

/** One part of an intelligence report. Must be idempotent: re-running replaces its own output for the report. */
interface IntelligenceComponent
{
    /**
     * @return array<string, mixed> small metadata stored on the report (counts, provider, model, cost)
     *
     * @throws AiException
     */
    public function run(IntelligenceReport $report, BusinessContext $context): array;
}
