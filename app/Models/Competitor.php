<?php

namespace App\Models;

use App\Enums\CompetitorStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competitor extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'business_id', 'name', 'website_url', 'domain', 'google_place_id', 'provider', 'provider_id', 'rating',
        'review_count', 'source', 'status', 'is_active', 'relevance_score', 'relevance_breakdown', 'discovered_in_scan_id',
        'category', 'monitoring_enabled', 'confirmed_at', 'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'status' => CompetitorStatus::class,
            'rating' => 'float',
            'review_count' => 'integer',
            'relevance_score' => 'integer',
            'relevance_breakdown' => 'array',
            'monitoring_enabled' => 'boolean',
            'confirmed_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<CompetitorSnapshot, $this> */
    public function snapshots(): HasMany
    {
        return $this->hasMany(CompetitorSnapshot::class);
    }

    public function isMonitored(): bool
    {
        return $this->status === CompetitorStatus::Active && $this->monitoring_enabled;
    }
}
