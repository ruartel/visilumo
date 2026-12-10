<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

final readonly class ReviewCollection
{
    /**
     * @param  list<Review>  $reviews  Only reviews actually returned by the provider (often a small sample).
     */
    public function __construct(
        public string $providerId,
        public array $reviews,
        public string $provider,
        public DataProvenance $provenance,
        public ?float $averageRating = null,
        public ?int $totalCount = null,
    ) {}
}
