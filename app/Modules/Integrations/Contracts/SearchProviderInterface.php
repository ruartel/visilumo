<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\SearchQuery;
use App\Modules\Integrations\Data\SearchResultSet;

/** Organic search results provider (a licensed SERP API; never scrape search engines directly). */
interface SearchProviderInterface
{
    public function key(): string;

    public function search(SearchQuery $query): SearchResultSet;
}
