<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GeoRun extends Model
{
    use BelongsToOrganization;

    protected $table = 'geo_runs';

    protected $fillable = ['business_id', 'requested_by', 'status', 'trigger', 'providers', 'samples_per_query', 'query_count', 'planned_requests', 'completed_requests', 'failed_requests', 'comparability_key', 'estimated_cost_micros', 'cost_micros', 'quota_consumed', 'active_lock', 'batch_id', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'providers' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cost_micros' => 'integer',
            'estimated_cost_micros' => 'integer',
            'quota_consumed' => 'integer',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<GeoResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(GeoResponse::class);
    }

    /** @return HasOne<GeoScore, $this> */
    public function score(): HasOne
    {
        return $this->hasOne(GeoScore::class);
    }
}
