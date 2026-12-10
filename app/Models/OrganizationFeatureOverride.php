<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-organization limit override (e.g. AGENCY custom deals). Managed by super admins only. */
class OrganizationFeatureOverride extends Model
{
    protected $fillable = ['organization_id', 'feature', 'limit_value', 'reason', 'expires_at'];

    protected function casts(): array
    {
        return ['limit_value' => 'integer', 'expires_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
