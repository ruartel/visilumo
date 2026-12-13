<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

final readonly class BusinessProfile
{
    /**
     * A value is NULL when the provider did not return it. Never estimate it.
     * $restricted lists fields the provider withholds or that were not requested (e.g. field-mask tier),
     * so the UI can say "restricted" instead of "missing".
     *
     * @param  list<string>  $categories  Provider category/type identifiers.
     * @param  list<string>|null  $openingHours  Human-readable weekday descriptions.
     * @param  list<Review>  $reviews  A provider SAMPLE (e.g. Google returns at most 5), never the full history.
     * @param  list<string>  $restricted
     */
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
        public array $categories = [],
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?string $businessStatus = null,
        public ?array $openingHours = null,
        public ?string $mapsUrl = null,
        public array $reviews = [],
        public array $restricted = [],
    ) {}

    public function isRestricted(string $field): bool
    {
        return in_array($field, $this->restricted, true);
    }
}
