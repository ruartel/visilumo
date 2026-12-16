<?php

namespace App\Modules\Integrations\Data;

final readonly class CompetitorDiscoveryRequest
{
    /**
     * @param  list<string>  $services
     * @param  list<string>  $serviceAreas
     */
    public function __construct(
        public string $category,
        public ?string $city,
        public string $countryCode = 'IL',
        public string $locale = 'he',
        public array $services = [],
        public array $serviceAreas = [],
        public ?float $latitude = null,
        public ?float $longitude = null,
        public int $limit = 10,
    ) {}
}
