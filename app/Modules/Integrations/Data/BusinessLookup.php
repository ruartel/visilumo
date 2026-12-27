<?php

namespace App\Modules\Integrations\Data;

final readonly class BusinessLookup
{
    /**
     * Optional fields help providers that support them narrow results; providers that do not
     * support a field must ignore it rather than invent a mapping.
     */
    public function __construct(
        public string $name,
        public ?string $city = null,
        public ?string $phone = null,
        public string $countryCode = 'IL',
        public string $locale = 'he',
        public ?string $address = null,
        public ?string $websiteUrl = null,
        public ?string $category = null,
        public int $limit = 5,
        /** Prefer results near this point (a bias, not a filter). */
        public ?float $latitude = null,
        public ?float $longitude = null,
        public int $radiusMeters = 20_000,
    ) {}
}
