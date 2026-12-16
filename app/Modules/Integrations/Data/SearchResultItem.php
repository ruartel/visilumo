<?php

namespace App\Modules\Integrations\Data;

use App\Enums\SearchResultType;

final readonly class SearchResultItem
{
    /** @param int $position 1-based position within its own result type (organic, paid or local pack). */
    public function __construct(
        public int $position,
        public string $title,
        public string $url,
        public string $domain,
        public ?string $snippet = null,
        public SearchResultType $type = SearchResultType::Organic,
    ) {}
}
