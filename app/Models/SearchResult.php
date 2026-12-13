<?php

namespace App\Models;

use App\Enums\SearchResultType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single result of a search query. Never merge result types into one ranking. */
class SearchResult extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = ['search_query_id', 'result_type', 'position', 'title', 'url', 'domain', 'description', 'is_business', 'competitor_id', 'matched_by'];

    protected function casts(): array
    {
        return [
            'result_type' => SearchResultType::class,
            'position' => 'integer',
            'is_business' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SearchQuery, $this> */
    public function searchQuery(): BelongsTo
    {
        return $this->belongsTo(SearchQuery::class, 'search_query_id');
    }

    /** @return BelongsTo<Competitor, $this> */
    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
