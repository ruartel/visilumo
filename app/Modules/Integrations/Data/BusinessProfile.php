<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

final readonly class BusinessProfile
{
    /** Rating and review count are null when the provider did not return them. Never estimate them. */
    public function __construct(
        public string $providerId,
        public string $name,
        public string $provider,
        public DataProvenance $provenance,
        public ?string $address = null,
        public ?string $phone = null,
        public ?string $websiteUrl = null,
        public ?float $rating = null,
        public ?int $reviewCount = null,
        public ?string $category = null,
    ) {}
}
