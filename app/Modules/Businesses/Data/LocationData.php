<?php

namespace App\Modules\Businesses\Data;

final readonly class LocationData
{
    public function __construct(
        public string $city,
        public ?string $addressLine = null,
        public ?string $name = null,
        public ?string $region = null,
        public ?string $postalCode = null,
        public string $countryCode = 'IL',
    ) {}

    /** @return array<string, mixed> */
    public function attributes(): array
    {
        return [
            'city' => $this->city,
            'address_line' => $this->addressLine,
            'name' => $this->name,
            'region' => $this->region,
            'postal_code' => $this->postalCode,
            'country_code' => $this->countryCode,
        ];
    }
}
