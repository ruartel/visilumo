<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GeoResponse extends Model
{
    use BelongsToOrganization;

    protected $table = 'geo_responses';

    protected $fillable = ['geo_run_id', 'geo_query_id', 'query_version', 'query_text', 'query_type', 'is_branded', 'provider', 'model', 'locale', 'location_context', 'web_grounded', 'sample_index', 'status', 'response_text', 'citations', 'has_citations', 'input_tokens', 'output_tokens', 'cost_micros', 'ai_execution_id', 'error', 'executed_at', 'text_expires_at'];

    protected function casts(): array
    {
        return [
            'citations' => 'array',
            'is_branded' => 'boolean',
            'web_grounded' => 'boolean',
            'has_citations' => 'boolean',
            'executed_at' => 'datetime',
            'text_expires_at' => 'datetime',
            'cost_micros' => 'integer',
        ];
    }

    /** @return BelongsTo<GeoRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(GeoRun::class, 'geo_run_id');
    }

    /** @return BelongsTo<GeoQuery, $this> */
    public function geoQuery(): BelongsTo
    {
        return $this->belongsTo(GeoQuery::class, 'geo_query_id');
    }

    /** @return HasMany<GeoMention, $this> */
    public function mentions(): HasMany
    {
        return $this->hasMany(GeoMention::class);
    }
}
