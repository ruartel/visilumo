<?php

namespace App\Modules\Discovery\Data;

use App\Modules\Discovery\Support\Normalizer;

/** Step 1 of the onboarding wizard: what the user tells us about the business. */
final readonly class OnboardingBusinessData
{
    /**
     * @param  list<string>  $alternativeNames
     * @param  list<string>  $serviceAreas
     * @param  list<string>  $services
     * @param  array<string, string>  $socialLinks  platform => URL
     */
    public function __construct(
        public string $name,
        public ?string $category,
        public string $countryCode,
        public ?string $city,
        public ?string $addressLine,
        public ?string $websiteUrl,
        public ?string $phone,
        public string $locale,
        public bool $hasPhysicalLocation,
        public array $alternativeNames = [],
        public array $serviceAreas = [],
        public array $services = [],
        public array $socialLinks = [],
    ) {}

    /** @param array<string, mixed> $v validated input */
    public static function fromArray(array $v): self
    {
        $social = [];
        foreach ((array) ($v['social_links'] ?? []) as $platform => $url) {
            if (is_string($url) && trim($url) !== '') {
                $social[(string) $platform] = trim($url);
            }
        }

        $hasLocation = (bool) ($v['has_physical_location'] ?? true);

        return new self(
            name: trim((string) $v['name']),
            category: self::nullable($v['category'] ?? null),
            countryCode: strtoupper((string) ($v['country_code'] ?? 'IL')),
            city: self::nullable($v['city'] ?? null),
            addressLine: $hasLocation ? self::nullable($v['address_line'] ?? null) : null,
            websiteUrl: ($v['has_website'] ?? true) ? self::nullable($v['website_url'] ?? null) : null,
            phone: self::nullable($v['phone'] ?? null),
            locale: (string) ($v['locale'] ?? 'he'),
            hasPhysicalLocation: $hasLocation,
            alternativeNames: Normalizer::list($v['alternative_names'] ?? null, 5, 160),
            serviceAreas: Normalizer::list($v['service_areas'] ?? null, 10),
            services: Normalizer::list($v['services'] ?? null, 10),
            socialLinks: $social,
        );
    }

    private static function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
