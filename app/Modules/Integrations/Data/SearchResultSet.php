<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;
use DateTimeImmutable;

final readonly class SearchResultSet
{
    /** @param list<SearchResultItem> $items */
    public function __construct(
        public SearchQuery $query,
        public array $items,
        public string $provider,
        public DateTimeImmutable $fetchedAt,
        public DataProvenance $provenance,
    ) {}

    /** 1-based position of the first result on $domain, or null when not found (never guessed). */
    public function positionOf(string $domain): ?int
    {
        $domain = strtolower(preg_replace('/^www\./', '', $domain) ?? $domain);
        foreach ($this->items as $item) {
            $itemDomain = strtolower(preg_replace('/^www\./', '', $item->domain) ?? $item->domain);
            if ($itemDomain === $domain || str_ends_with($itemDomain, '.'.$domain)) {
                return $item->position;
            }
        }

        return null;
    }
}
