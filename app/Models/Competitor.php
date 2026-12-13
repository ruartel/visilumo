<?php

namespace App\Models;

use App\Enums\CompetitorStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Competitor extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'business_id', 'name', 'website_url', 'domain', 'google_place_id', 'provider', 'provider_id', 'rating',
        'review_count', 'source', 'status', 'is_active', 'discovery_score', 'discovery_reasons', 'discovered_in_scan_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'status' => CompetitorStatus::class,
            'rating' => 'float',
            'review_count' => 'integer',
            'discovery_score' => 'integer',
            'discovery_reasons' => 'array',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
