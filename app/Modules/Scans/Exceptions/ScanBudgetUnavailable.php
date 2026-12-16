<?php

namespace App\Modules\Scans\Exceptions;

use RuntimeException;

/** The platform cannot reserve API budget for the scan right now (kill switch or daily budget). */
class ScanBudgetUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(__('scans.errors.budget_unavailable'));
    }
}
