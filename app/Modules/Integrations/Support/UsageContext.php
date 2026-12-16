<?php

namespace App\Modules\Integrations\Support;

/**
 * Attribution for API usage and budget reservations while work runs for an organization, business,
 * user or scan. Scoped singleton (reset per request/job). Providers stay unaware of scans.
 */
class UsageContext
{
    /** @var array{organization_id?: int, scan_id?: int, business_id?: int, user_id?: int} */
    private array $attributes = [];

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runFor(?int $organizationId, ?int $scanId, callable $callback, ?int $businessId = null, ?int $userId = null): mixed
    {
        $previous = $this->attributes;
        $this->attributes = array_filter([
            'organization_id' => $organizationId,
            'scan_id' => $scanId,
            'business_id' => $businessId,
            'user_id' => $userId,
        ], fn ($v) => $v !== null);

        try {
            return $callback();
        } finally {
            $this->attributes = $previous;
        }
    }

    /** @return array{organization_id?: int, scan_id?: int, business_id?: int, user_id?: int} */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function organizationId(): ?int
    {
        return $this->attributes['organization_id'] ?? null;
    }

    public function scanId(): ?int
    {
        return $this->attributes['scan_id'] ?? null;
    }
}
