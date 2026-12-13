<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A listing returned by a business-data provider during discovery. Short-lived: unselected rows
 * are pruned (provider caching terms). Selecting one never proves ownership.
 */
class BusinessDiscoveryCandidate extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'business_id', 'provider', 'provider_id', 'name', 'address', 'phone', 'website_url', 'category', 'rating',
        'review_count', 'provenance', 'confidence', 'confidence_band', 'match_breakdown', 'is_selected',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'float',
            'review_count' => 'integer',
            'provenance' => DataProvenance::class,
            'confidence' => 'integer',
            'match_breakdown' => 'array',
            'is_selected' => 'boolean',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
