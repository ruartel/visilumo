<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteAudit extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'business_id', 'scan_id', 'url', 'strategy', 'provider', 'provenance', 'performance_score', 'seo_score',
        'accessibility_score', 'best_practices_score', 'metrics',
    ];

    protected function casts(): array
    {
        return [
            'provenance' => DataProvenance::class,
            'performance_score' => 'integer',
            'seo_score' => 'integer',
            'accessibility_score' => 'integer',
            'best_practices_score' => 'integer',
            'metrics' => 'array',
        ];
    }

    /** @return array<string, int|null> */
    public function categoryScores(): array
    {
        return [
            'performance' => $this->performance_score,
            'seo' => $this->seo_score,
            'accessibility' => $this->accessibility_score,
            'best_practices' => $this->best_practices_score,
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }
}
