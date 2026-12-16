<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;
use App\Enums\SearchResultType;
use DateTimeImmutable;

final readonly class SearchResultSet
{
    /** @param list<SearchResultItem> $items Organic, paid and local-pack items; filter by type before ranking. */
    public function __construct(
        public SearchRequest $query,
        public array $items,
        public string $provider,
        public DateTimeImmutable $fetchedAt,
        public DataProvenance $provenance,
    ) {}

    /** @return list<SearchResultItem> */
    public function ofType(SearchResultType $type): array
    {
        return array_values(array_filter($this->items, fn (SearchResultItem $i) => $i->type === $type));
    }

    /** Position of the first result of $type on $domain (or a subdomain), or null when not found (never guessed). */
    public function positionOf(string $domain, SearchResultType $type = SearchResultType::Organic): ?int
    {
        $domain = strtolower(preg_replace('/^www\./', '', $domain) ?? $domain);
        foreach ($this->ofType($type) as $item) {
            $itemDomain = strtolower(preg_replace('/^www\./', '', $item->domain) ?? $item->domain);
            if ($itemDomain !== '' && ($itemDomain === $domain || str_ends_with($itemDomain, '.'.$domain))) {
                return $item->position;
            }
        }

        return null;
    }
}
