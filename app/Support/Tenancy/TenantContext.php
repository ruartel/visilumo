<?php

namespace App\Support\Tenancy;

use App\Models\Organization;

/**
 * Holds the organization the current request (or job) is acting for.
 *
 * Registered as a scoped singleton so it is reset between requests and
 * queued jobs (Octane/queue safe). Models using BelongsToOrganization are
 * automatically filtered to this organization while it is set.
 */
class TenantContext
{
    private ?Organization $organization = null;

    public function set(Organization $organization): void
    {
        $this->organization = $organization;
    }

    public function clear(): void
    {
        $this->organization = null;
    }

    public function has(): bool
    {
        return $this->organization !== null;
    }

    public function get(): ?Organization
    {
        return $this->organization;
    }

    public function id(): ?int
    {
        return $this->organization?->getKey();
    }

    /**
     * Run a callback as a given organization, restoring the previous context afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Organization $organization, callable $callback): mixed
    {
        $previous = $this->organization;
        $this->organization = $organization;

        try {
            return $callback();
        } finally {
            $this->organization = $previous;
        }
    }
}
