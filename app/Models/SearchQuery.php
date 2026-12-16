<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Enums\KeywordIntent;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One keyword checked in one scan, with its search context. Positions are per result type. */
class SearchQuery extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['scan_id', 'business_id', 'business_keyword_id', 'keyword', 'intent', 'country_code', 'location', 'language', 'device', 'engine', 'max_results', 'provider', 'status', 'organic_position', 'local_pack_position', 'paid_position', 'organic_count', 'paid_count', 'local_pack_count', 'provenance', 'error', 'collected_at'];

    protected function casts(): array
    {
        return [
            'intent' => KeywordIntent::class,
            'provenance' => DataProvenance::class,
            'organic_position' => 'integer',
            'local_pack_position' => 'integer',
            'paid_position' => 'integer',
            'max_results' => 'integer',
            'collected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<SearchResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(SearchResult::class);
    }
}
