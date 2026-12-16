<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiUsageLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id', 'user_id', 'business_id', 'scan_id', 'provider_request_id', 'provider', 'operation', 'request_type',
        'units', 'estimated_cost_micros', 'http_status', 'input_tokens',
        'output_tokens', 'cost_micros', 'model', 'task_type', 'ai_execution_id', 'cached_tokens', 'web_search_calls', 'cost_currency', 'success', 'cached', 'duration_ms', 'error',
    ];

    protected function casts(): array
    {
        return [
            'cost_micros' => 'integer',
            'success' => 'boolean',
            'cached' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
