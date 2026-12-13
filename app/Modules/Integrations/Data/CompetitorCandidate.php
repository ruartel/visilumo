<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

/** A possible competitor returned by a discovery source, before relevance scoring. */
final readonly class CompetitorCandidate
{
    /** @param list<string> $categories */
    public function __construct(
        public string $name,
        public string $source,
        public DataProvenance $provenance,
        public ?string $websiteUrl = null,
        public ?string $provider = null,
        public ?string $providerId = null,
        public array $categories = [],
        public ?float $rating = null,
        public ?int $reviewCount = null,
        public ?float $distanceKm = null,
        public ?string $city = null,
    ) {}
}
