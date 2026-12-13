<?php

namespace App\Modules\Integrations\Data;

final readonly class SearchQuery
{
    /**
     * @param  string|null  $targetDomain  Used ONLY by the fake provider to simulate where the business ranks.
     *                                     Real drivers must ignore it and never send it to a provider.
     */
    public function __construct(
        public string $keyword,
        public string $locale = 'he',
        public string $countryCode = 'IL',
        public ?string $city = null,
        public int $limit = 20,
        public ?string $targetDomain = null,
    ) {}

    public function cacheKey(): string
    {
        return hash('sha256', implode('|', [mb_strtolower($this->keyword), $this->locale, $this->countryCode, (string) $this->city, $this->limit]));
    }
}
