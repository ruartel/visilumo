<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiUsageLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id', 'scan_id', 'provider', 'operation', 'units', 'input_tokens',
        'output_tokens', 'cost_micros', 'cost_currency', 'success', 'cached', 'duration_ms', 'error',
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
