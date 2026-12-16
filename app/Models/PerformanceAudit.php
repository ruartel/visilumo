<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** PageSpeed Insights result. Lab (Lighthouse) and field (real-user) data are kept separate. */
class PerformanceAudit extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['business_id', 'scan_id', 'competitor_id', 'url', 'strategy', 'provider', 'provenance', 'status', 'performance_score', 'accessibility_score', 'best_practices_score', 'seo_score', 'lab_metrics', 'field_metrics', 'field_scope', 'field_overall_category', 'lighthouse_version', 'config', 'error', 'analyzed_at'];

    protected function casts(): array
    {
        return [
            'provenance' => DataProvenance::class,
            'performance_score' => 'integer',
            'accessibility_score' => 'integer',
            'best_practices_score' => 'integer',
            'seo_score' => 'integer',
            'lab_metrics' => 'array',
            'field_metrics' => 'array',
            'config' => 'array',
            'analyzed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return BelongsTo<Competitor, $this> */
    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    /** @return array<string, int|null> */
    public function categoryScores(): array
    {
        return [
            'performance' => $this->performance_score,
            'accessibility' => $this->accessibility_score,
            'best_practices' => $this->best_practices_score,
            'seo' => $this->seo_score,
        ];
    }
}
