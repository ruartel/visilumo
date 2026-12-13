<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchQuery;
use App\Modules\Integrations\Data\SearchResultItem;
use App\Modules\Integrations\Data\SearchResultSet;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use DateTimeImmutable;

/**
 * Returns deterministic results on reserved example.* domains (RFC 2606). Marked as Simulated.
 * When SearchQuery::$targetDomain is set, that domain is placed at a deterministic position for
 * roughly three of four keywords (and absent otherwise), so local demos show realistic variety.
 */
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
        $count = min($query->limit, 20);

        $targetPosition = null;
        if ($query->targetDomain !== null && $seed % 4 !== 0) {
            $targetPosition = 1 + intdiv($seed, 4) % 18;
        }

        for ($i = 1; $i <= $count; $i++) {
            $domain = $i === $targetPosition ? $query->targetDomain : sprintf('site%d.example.com', ($seed + $i) % 97);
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
