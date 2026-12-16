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

    /** @var array{task_type?: string, model?: string, ai_execution_id?: int} AI attribution, usage logs only. */
    private array $ai = [];

    /**
     * Adds AI attribution (task, model, execution) to usage logs written while $callback runs.
     * Also marks the work as AI so ApiBudgetService applies the AI budgets.
     *
     * @template T
     *
     * @param  array{task_type?: string, model?: string, ai_execution_id?: int}  $attributes
     * @param  callable(): T  $callback
     * @return T
     */
    public function runForAi(array $attributes, callable $callback): mixed
    {
        $previous = $this->ai;
        $this->ai = array_filter($attributes, fn ($v) => $v !== null);

        try {
            return $callback();
        } finally {
            $this->ai = $previous;
        }
    }

    /** @return array{task_type?: string, model?: string, ai_execution_id?: int} */
    public function aiAttributes(): array
    {
        return $this->ai;
    }

    public function isAi(): bool
    {
        return $this->ai !== [];
    }

    public function businessId(): ?int
    {
        return $this->attributes['business_id'] ?? null;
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
