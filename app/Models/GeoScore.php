<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeoScore extends Model
{
    use BelongsToOrganization;

    protected $table = 'geo_scores';

    protected $fillable = ['business_id', 'geo_run_id', 'version', 'comparability_key', 'status', 'ai_visibility_score', 'mention_rate', 'recommendation_rate', 'competitor_mention_rate', 'citation_rate', 'branded_mention_rate', 'valid_observations', 'branded_observations', 'failed_observations', 'data_coverage', 'by_provider', 'by_query', 'competitors', 'computed_at'];

    protected function casts(): array
    {
        return [
            'by_provider' => 'array',
            'by_query' => 'array',
            'competitors' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<GeoRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(GeoRun::class, 'geo_run_id');
    }
}
