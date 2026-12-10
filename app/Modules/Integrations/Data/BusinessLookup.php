<?php

namespace App\Modules\Integrations\Data;

final readonly class BusinessLookup
{
    public function __construct(
        public string $name,
        public ?string $city = null,
        public ?string $phone = null,
        public string $countryCode = 'IL',
        public string $locale = 'he',
    ) {}
}
