<?php

namespace App\Models;

use App\Enums\GeoQueryType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeoQuery extends Model
{
    use BelongsToOrganization;

    protected $table = 'geo_queries';

    protected $fillable = ['business_id', 'query_text', 'query_type', 'is_branded', 'locale', 'country_code', 'location_context', 'version', 'is_active', 'source', 'created_by'];

    protected function casts(): array
    {
        return [
            'query_type' => GeoQueryType::class,
            'is_branded' => 'boolean',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
