<?php

namespace App\Modules\Integrations\Data;

final readonly class SearchResultItem
{
    public function __construct(
        public int $position,
        public string $title,
        public string $url,
        public string $domain,
        public ?string $snippet = null,
    ) {}
}
