<?php

namespace App\Modules\Integrations\Support;

/**
 * Attribution for API usage rows recorded while work runs for an organization or a scan.
 * Scoped singleton (reset per request/job). Providers stay unaware of scans.
 */
class UsageContext
{
    private ?int $organizationId = null;

    private ?int $scanId = null;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runFor(?int $organizationId, ?int $scanId, callable $callback): mixed
    {
        [$previousOrg, $previousScan] = [$this->organizationId, $this->scanId];
        [$this->organizationId, $this->scanId] = [$organizationId, $scanId];

        try {
            return $callback();
        } finally {
            [$this->organizationId, $this->scanId] = [$previousOrg, $previousScan];
        }
    }

    /** @return array{organization_id?: int, scan_id?: int} */
    public function attributes(): array
    {
        return array_filter(['organization_id' => $this->organizationId, 'scan_id' => $this->scanId], fn ($v) => $v !== null);
    }
}
