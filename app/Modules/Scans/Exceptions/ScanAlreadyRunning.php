<?php

namespace App\Modules\Scans\Exceptions;

use App\Models\Scan;
use RuntimeException;

class ScanAlreadyRunning extends RuntimeException
{
    public function __construct(public readonly ?Scan $scan = null)
    {
        parent::__construct(__('scans.errors.already_running'));
    }
}
