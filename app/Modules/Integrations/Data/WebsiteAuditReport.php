<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

/** Result of a native website audit. Page data is extracted from untrusted HTML: escape on render. */
final readonly class WebsiteAuditReport
{
    /**
     * @param  'completed'|'partial'|'failed'|'blocked'  $status
     * @param  list<array<string, mixed>>  $pages  see App\Modules\WebsiteAudit\HtmlPageAnalyzer::analyze()
     * @param  list<AuditCheckResult>  $checks
     * @param  array<string, int|null>  $scores  technical, onpage, conversion (NULL = no applicable checks)
     */
    public function __construct(
        public string $url,
        public ?string $finalUrl,
        public string $status,
        public string $provider,
        public DataProvenance $provenance,
        public array $pages = [],
        public array $checks = [],
        public array $scores = [],
        public ?string $robotsStatus = null,
        public ?string $sitemapStatus = null,
        public ?bool $https = null,
        public ?bool $sslValid = null,
        public ?bool $httpRedirectsToHttps = null,
        public ?string $error = null,
    ) {}
}
