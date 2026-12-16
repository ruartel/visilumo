<?php

namespace App\Modules\Integrations\Data;

final readonly class WebsiteAuditRequest
{
    public function __construct(
        public string $url,
        public int $maxPages = 1,
        public int $maxDepth = 2,
        public bool $checkLinks = true,
    ) {}
}
