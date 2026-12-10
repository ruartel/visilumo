<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Data\WebsiteAuditResult;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;

class FakeWebsiteAuditProvider implements WebsiteAuditProviderInterface
{
    public function __construct(
        private readonly ApiUsageRecorder $usage,
        private readonly UrlSafetyValidator $urls,
    ) {}

    public function key(): string
    {
        return 'fake_website_audit';
    }

    public function audit(string $url, string $strategy = 'mobile', string $locale = 'he'): WebsiteAuditResult
    {
        // Same input validation as a real provider; no network access is made.
        if ($error = $this->urls->validate($url)) {
            throw new UnsafeUrlException($error);
        }

        $this->usage->record('fake', 'website.audit');
        $seed = crc32($url.$strategy);

        return new WebsiteAuditResult(
            url: $url,
            strategy: $strategy,
            provider: $this->key(),
            provenance: DataProvenance::Simulated,
            performanceScore: 50 + $seed % 50,
            seoScore: 60 + $seed % 40,
            accessibilityScore: 55 + $seed % 45,
            bestPracticesScore: 65 + $seed % 35,
            metrics: ['largest_contentful_paint_ms' => 1500 + $seed % 3000],
        );
    }
}
