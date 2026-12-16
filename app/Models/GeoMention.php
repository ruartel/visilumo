<?php

namespace App\Models;

use App\Enums\MentionType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeoMention extends Model
{
    use BelongsToOrganization;

    protected $table = 'geo_mentions';

    protected $fillable = ['geo_response_id', 'business_id', 'entity_type', 'competitor_id', 'entity_name', 'match_method', 'confidence', 'mention_type', 'excerpt', 'citation_url', 'order_in_response'];

    protected function casts(): array
    {
        return [
            'mention_type' => MentionType::class,
            'confidence' => 'integer',
        ];
    }

    /** @return BelongsTo<GeoResponse, $this> */
    public function response(): BelongsTo
    {
        return $this->belongsTo(GeoResponse::class, 'geo_response_id');
    }
}
