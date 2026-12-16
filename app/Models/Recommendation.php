<?php

namespace App\Models;

use App\Enums\Level;
use App\Enums\RecommendationCategory;
use App\Enums\RecommendationPriority;
use App\Enums\RecommendationStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recommendation extends Model
{
    use BelongsToOrganization;

    protected $table = 'recommendations';

    protected $fillable = ['business_id', 'business_intelligence_report_id', 'first_seen_scan_id', 'last_seen_scan_id', 'ai_execution_id', 'fingerprint', 'source', 'category', 'priority', 'priority_score', 'impact', 'effort', 'confidence', 'locale', 'title', 'problem', 'why_it_matters', 'solution', 'steps', 'cost_range', 'tech_level', 'verification_method', 'goal', 'status', 'times_seen', 'resolved_at', 'dismissed_at'];

    protected function casts(): array
    {
        return [
            'category' => RecommendationCategory::class,
            'priority' => RecommendationPriority::class,
            'status' => RecommendationStatus::class,
            'impact' => Level::class,
            'effort' => Level::class,
            'confidence' => Level::class,
            'steps' => 'array',
            'resolved_at' => 'datetime',
            'dismissed_at' => 'datetime',
            'priority_score' => 'integer',
            'times_seen' => 'integer',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<RecommendationEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(RecommendationEvidence::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
