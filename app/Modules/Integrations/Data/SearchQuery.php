<?php

namespace App\Modules\Integrations\Data;

final readonly class SearchQuery
{
    public function __construct(
        public string $keyword,
        public string $locale = 'he',
        public string $countryCode = 'IL',
        public ?string $city = null,
        public int $limit = 20,
    ) {}

    public function cacheKey(): string
    {
        return hash('sha256', implode('|', [mb_strtolower($this->keyword), $this->locale, $this->countryCode, (string) $this->city, $this->limit]));
    }
}
