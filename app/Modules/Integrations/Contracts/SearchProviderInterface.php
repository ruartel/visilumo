<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\SearchRequest;
use App\Modules\Integrations\Data\SearchResultSet;

/**
 * Search engine results from a licensed SERP API (never scrape search engines directly).
 * Implementations return organic, paid and local-pack items with their own per-type positions.
 */
interface SearchProviderInterface
{
    public function key(): string;

    public function search(SearchRequest $query): SearchResultSet;
}
