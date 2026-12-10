<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Tenant-owned model.
 *
 * - Queries are filtered to the current organization while a TenantContext is set
 *   (every authenticated customer request sets one via the `tenant` middleware).
 * - organization_id is filled from the context on create, and a model can never be
 *   created for a different organization than the active one.
 *
 * Policies re-check organization ownership as a second, independent layer.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function ($model): void {
            $context = app(TenantContext::class);

            if (empty($model->organization_id) && $context->has()) {
                $model->organization_id = $context->id();
            }

            if (empty($model->organization_id)) {
                throw new LogicException(static::class.' cannot be created without an organization.');
            }

            if ($context->has() && (int) $model->organization_id !== $context->id()) {
                throw new LogicException('Cannot create '.static::class.' for another organization.');
            }
        });

        static::updating(function ($model): void {
            if ($model->isDirty('organization_id') && $model->getOriginal('organization_id') !== null) {
                throw new LogicException('Tenant-owned records cannot be moved between organizations.');
            }
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
