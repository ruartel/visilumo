<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\WebsiteAuditResult;

/** Website performance / SEO audits (e.g. Google PageSpeed Insights). */
interface WebsiteAuditProviderInterface
{
    public function key(): string;

    /** @param 'mobile'|'desktop' $strategy */
    public function audit(string $url, string $strategy = 'mobile', string $locale = 'he'): WebsiteAuditResult;
}
