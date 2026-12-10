<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchQuery;
use App\Modules\Integrations\Data\SearchResultItem;
use App\Modules\Integrations\Data\SearchResultSet;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use DateTimeImmutable;

/** Returns deterministic results on reserved example.* domains (RFC 2606). Marked as Simulated. */
class FakeSearchProvider implements SearchProviderInterface
{
    public function __construct(private readonly ApiUsageRecorder $usage) {}

    public function key(): string
    {
        return 'fake_search';
    }

    public function search(SearchQuery $query): SearchResultSet
    {
        $seed = crc32($query->cacheKey());
        $items = [];
        $count = min($query->limit, 10);

        for ($i = 1; $i <= $count; $i++) {
            $domain = sprintf('site%d.example.com', ($seed + $i) % 97);
            $items[] = new SearchResultItem(
                position: $i,
                title: "Simulated result {$i} for \"{$query->keyword}\"",
                url: "https://{$domain}/",
                domain: $domain,
                snippet: 'Simulated snippet. Not a real search result.',
            );
        }

        $this->usage->record('fake', 'search.query');

        return new SearchResultSet($query, $items, $this->key(), new DateTimeImmutable, DataProvenance::Simulated);
    }
}
