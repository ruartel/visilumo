<?php

namespace App\Modules\Integrations\Data;

/** Provider-independent search request. Every field is stored with the results as search context. */
final readonly class SearchRequest
{
    /**
     * @param  string  $locale  Interface/results language (he, en).
     * @param  string|null  $city  Location the search is made from; NULL = country level.
     * @param  'mobile'|'desktop'  $device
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
        public string $device = 'mobile',
        public string $engine = 'google',
    ) {}

    /** Identifies identical requests for de-duplication. Excludes $targetDomain (fake-only). */
    public function cacheKey(): string
    {
        return hash('sha256', implode('|', [
            mb_strtolower(trim($this->keyword)), $this->locale, $this->countryCode, mb_strtolower((string) $this->city),
            $this->limit, $this->device, $this->engine,
        ]));
    }
}
