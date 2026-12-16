<?php

namespace App\Modules\Scans\Events;

use App\Models\Scan;
use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched once when a scan ends with results (completed or partial). */
class ScanFinished
{
    use Dispatchable;

    public function __construct(public readonly Scan $scan) {}
}
