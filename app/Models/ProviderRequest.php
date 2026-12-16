<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ledger of paid provider requests: budget reservation, settlement and (where provider terms allow)
 * a normalized response kept for de-duplication. Platform-level table: admin only, no tenant scope.
 */
class ProviderRequest extends Model
{
    public const STATUS_RESERVED = 'reserved';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'organization_id', 'user_id', 'business_id', 'scan_id', 'provider', 'operation', 'request_type', 'request_hash',
        'status', 'estimated_cost_micros', 'actual_cost_micros', 'currency', 'http_status', 'duration_ms', 'error_code',
        'budget_ids', 'response', 'cache_expires_at',
    ];

    /** The normalized response is never serialized to the admin UI as-is. */
    protected $hidden = ['response'];

    protected function casts(): array
    {
        return [
            'estimated_cost_micros' => 'integer',
            'actual_cost_micros' => 'integer',
            'budget_ids' => 'array',
            'response' => 'array',
            'cache_expires_at' => 'datetime',
        ];
    }
}
