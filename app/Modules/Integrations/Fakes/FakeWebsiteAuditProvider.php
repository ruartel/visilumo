<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Data\WebsiteAuditReport;
use App\Modules\Integrations\Data\WebsiteAuditRequest;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Security\UrlSafetyValidator;
use App\Modules\WebsiteAudit\AuditCheckRunner;
use App\Modules\WebsiteAudit\WebsiteAuditScorer;

/**
 * Offline website audit: builds deterministic simulated pages and runs the REAL check and scoring logic
 * on them, so the UI and findings are exercised without any network access.
 */
class FakeWebsiteAuditProvider implements WebsiteAuditProviderInterface
{
    public function __construct(
        private readonly ApiUsageRecorder $usage,
        private readonly UrlSafetyValidator $urls,
        private readonly AuditCheckRunner $checks,
        private readonly WebsiteAuditScorer $scorer,
    ) {}

    public function key(): string
    {
        return 'fake_website_audit';
    }

    public function audit(WebsiteAuditRequest $request): WebsiteAuditReport
    {
        if (! $this->urls->isSafe($request->url)) {
            return new WebsiteAuditReport($request->url, null, 'blocked', $this->key(), DataProvenance::Simulated, error: 'unsafe_url');
        }

        $this->usage->record('fake', 'website.audit', ['units' => $request->maxPages]);
        $seed = crc32($request->url);
        $base = rtrim($request->url, '/');
        $https = str_starts_with($request->url, 'https://');

        $pages = [];
        $count = max(1, min($request->maxPages, 3 + $seed % 4));
        for ($i = 0; $i < $count; $i++) {
            $s = $seed + $i * 31;
            $pages[] = [
                'url' => $i === 0 ? $request->url : $base.'/page-'.$i,
                'final_url' => $i === 0 ? $request->url : $base.'/page-'.$i,
                'depth' => $i === 0 ? 0 : 1,
                'status' => 200,
                'content_type' => 'text/html; charset=utf-8',
                'x_robots_tag' => null,
                'response_ms' => 200 + $s % 900,
                'bytes' => 20_000 + $s % 80_000,
                'truncated' => false,
                'redirects' => $i === 0 ? $s % 2 : 0,
                'error' => null,
                'analysis' => [
                    'title' => $s % 7 === 0 ? null : '[Simulated] Page title '.$i,
                    'meta_description' => $s % 3 === 0 ? null : '[Simulated] A description of this simulated page that is long enough to count as present.',
                    'h1_count' => $s % 5 === 0 ? 0 : 1,
                    'headings' => $s % 4 === 0 ? [1, 3] : [1, 2, 2, 3],
                    'canonical' => $s % 2 ? $base.'/' : null,
                    'noindex' => false,
                    'lang' => $s % 6 === 0 ? null : 'he',
                    'has_viewport' => $s % 9 !== 0,
                    'images' => 4 + $s % 10,
                    'images_missing_alt' => $s % 6,
                    'mixed_content' => [],
                    'mixed_content_count' => 0,
                    'internal_links' => [],
                    'external_links' => 3,
                    'social' => $s % 2 ? ['facebook', 'instagram'] : [],
                    'tel_links' => $s % 3 ? 1 : 0,
                    'has_phone' => $s % 4 !== 0,
                    'has_email' => $s % 2 === 0,
                    'whatsapp' => $s % 5 < 2,
                    'contact_links' => $s % 2 ? [$base.'/contact'] : [],
                    'contact_form' => $s % 3 === 0,
                    'cta_count' => $s % 4,
                    'has_address' => $s % 2 === 1,
                    'structured_data' => $s % 3 === 0 ? ['LocalBusiness'] : [],
                    'open_graph' => $s % 2 ? ['og:title', 'og:image'] : ['og:title'],
                    'word_count' => 300 + $s % 900,
                ],
            ];
        }

        $site = [
            'https' => $https,
            'ssl_valid' => $https ? true : null,
            'http_redirects_to_https' => $https ? $seed % 4 !== 0 : null,
            'robots_status' => $seed % 3 === 0 ? 'missing' : 'found',
            'robots_allows_home' => true,
            'sitemap_status' => $seed % 2 === 0 ? 'missing' : 'found',
            'links' => ['checked' => $count + 5, 'broken' => $seed % 4 === 0 ? [['url' => $base.'/old-page', 'status' => 404]] : []],
        ];
        $checks = $this->checks->run($site, $pages);

        return new WebsiteAuditReport(
            url: $request->url,
            finalUrl: $request->url,
            status: 'completed',
            provider: $this->key(),
            provenance: DataProvenance::Simulated,
            pages: $pages,
            checks: $checks,
            scores: $this->scorer->scores($checks),
            robotsStatus: $site['robots_status'],
            sitemapStatus: $site['sitemap_status'],
            https: $https,
            sslValid: $site['ssl_valid'],
            httpRedirectsToHttps: $site['http_redirects_to_https'],
        );
    }
}
