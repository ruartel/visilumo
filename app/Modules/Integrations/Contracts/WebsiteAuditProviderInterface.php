<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\WebsiteAuditReport;
use App\Modules\Integrations\Data\WebsiteAuditRequest;

/**
 * Website audit by crawling the site (technical, on-page, conversion checks). Implementations must fetch
 * only through App\Modules\Security\Http\SafeHttpFetcher, respect robots.txt, never execute JavaScript
 * and never submit forms.
 */
interface WebsiteAuditProviderInterface
{
    public function key(): string;

    public function audit(WebsiteAuditRequest $request): WebsiteAuditReport;
}
