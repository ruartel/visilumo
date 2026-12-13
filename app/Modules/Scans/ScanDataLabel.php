<?php

namespace App\Modules\Scans;

use App\Enums\DataProvenance;
use App\Models\Scan;

/** Whether a scan's results contain simulated (fake-provider) data, so the UI can label it as demo data. */
class ScanDataLabel
{
    /** @var array<int, bool> */
    private array $cache = [];

    public function simulated(Scan $scan): bool
    {
        return $this->cache[$scan->getKey()] ??= $scan->results()->where('provenance', DataProvenance::Simulated->value)->exists()
            || $scan->searchQueries()->where('provenance', DataProvenance::Simulated->value)->exists();
    }
}
