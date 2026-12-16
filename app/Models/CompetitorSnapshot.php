<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Comparable metrics of a competitor at one scan. NULL = not available, never 0. */
class CompetitorSnapshot extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['competitor_id', 'business_id', 'scan_id', 'rating', 'review_count', 'search_appearances', 'keywords_checked', 'average_position', 'performance_score', 'audit_score', 'completeness', 'availability', 'provenance', 'provider_data_expires_at', 'collected_at'];

    protected function casts(): array
    {
        return [
            'rating' => 'float',
            'review_count' => 'integer',
            'search_appearances' => 'integer',
            'keywords_checked' => 'integer',
            'average_position' => 'float',
            'performance_score' => 'integer',
            'audit_score' => 'integer',
            'completeness' => 'integer',
            'availability' => 'array',
            'provenance' => DataProvenance::class,
            'provider_data_expires_at' => 'datetime',
            'collected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Competitor, $this> */
    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }
}
