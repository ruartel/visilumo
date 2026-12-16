<?php

namespace App\Modules\Integrations\Providers;

use App\Enums\DataProvenance;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Data\WebsiteAuditReport;
use App\Modules\Integrations\Data\WebsiteAuditRequest;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Security\Http\SafeHttpFetcher;
use App\Modules\Security\UrlSafetyValidator;
use App\Modules\WebsiteAudit\AuditCheckRunner;
use App\Modules\WebsiteAudit\RobotsTxt;
use App\Modules\WebsiteAudit\WebsiteAuditScorer;
use App\Modules\WebsiteAudit\WebsiteCrawler;

/**
 * Visilumo's own website audit: crawls the site within plan limits through SafeHttpFetcher (SSRF-safe),
 * respects robots.txt, identifies itself with the Visilumo user agent, never runs JavaScript and never
 * submits forms. No paid API is involved; usage is recorded with zero cost for visibility.
 */
class NativeWebsiteAuditProvider implements WebsiteAuditProviderInterface
{
    public function __construct(
        private readonly SafeHttpFetcher $fetcher,
        private readonly WebsiteCrawler $crawler,
        private readonly AuditCheckRunner $checks,
        private readonly WebsiteAuditScorer $scorer,
        private readonly UrlSafetyValidator $urls,
        private readonly ApiUsageRecorder $usage,
    ) {}

    public function key(): string
    {
        return 'native';
    }

    public function audit(WebsiteAuditRequest $request): WebsiteAuditReport
    {
        $config = config('visilumo.website_audit');
        $deadline = microtime(true) + (int) ($config['max_total_seconds'] ?? 120);
        $maxPages = max(1, min((int) ($config['max_pages'] ?? 20), $request->maxPages));
        $maxDepth = max(0, min((int) ($config['max_depth'] ?? 3), $request->maxDepth));
        $url = $this->normalize($request->url);

        if ($url === null || ! $this->urls->isSafe($url)) {
            return $this->report($request->url, null, 'blocked', error: 'unsafe_url');
        }

        $this->usage->record('native', 'website.audit', ['units' => $maxPages]);

        // robots.txt first: never fetch pages the site asks us not to.
        $origin = $this->origin($url);
        [$robots, $robotsStatus] = $this->robots($origin);
        $homePath = parse_url($url, PHP_URL_PATH) ?: '/';
        if ($robots && ! $robots->allows($homePath)) {
            return $this->report($url, null, 'blocked', robotsStatus: 'disallowed', site: ['robots_allows_home' => false], error: 'robots_disallowed');
        }

        $home = $this->fetcher->get($url);
        if ($home->error === 'unsafe_url') {
            return $this->report($url, $home->finalUrl, 'blocked', error: 'unsafe_url');
        }

        $finalUrl = $home->finalUrl;
        $https = str_starts_with(strtolower($finalUrl), 'https://');
        $sslValid = $home->error === 'ssl_error' ? false : ($https && $home->status !== null ? true : null);

        if ($home->status === null) {
            $page = $this->crawler->page($home, 0);

            return $this->report($url, $finalUrl, 'failed', [$page], robotsStatus: $robotsStatus, site: [
                'https' => $https ?: null, 'ssl_valid' => $sslValid, 'robots_allows_home' => true,
            ], error: $home->error ?? 'unreachable');
        }

        $finalOrigin = $this->origin($finalUrl);
        if ($finalOrigin !== $origin && Normalizer::domain($finalOrigin) !== Normalizer::domain($origin)) {
            [$robots, $robotsStatus] = $this->robots($finalOrigin);
        }

        $sitemapStatus = $this->sitemap($finalOrigin, $robots);
        $httpRedirects = $https ? $this->httpRedirectsToHttps($finalUrl) : null;

        $pages = $this->crawler->crawl($home, $maxPages, $maxDepth, $robots, $deadline);
        $links = $request->checkLinks
            ? $this->crawler->checkLinks($pages, (int) ($config['max_link_checks'] ?? 30), $robots, $deadline)
            : null;

        $site = [
            'https' => $https,
            'ssl_valid' => $sslValid,
            'http_redirects_to_https' => $httpRedirects,
            'robots_status' => $robotsStatus,
            'robots_allows_home' => true,
            'sitemap_status' => $sitemapStatus,
            'links' => $links,
        ];
        $timedOut = microtime(true) >= $deadline;

        return $this->report($url, $finalUrl, $timedOut ? 'partial' : 'completed', $pages, $robotsStatus, $sitemapStatus, $site, $timedOut ? 'time_limit' : null);
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  array<string, mixed>  $site
     */
    private function report(string $url, ?string $finalUrl, string $status, array $pages = [], ?string $robotsStatus = null, ?string $sitemapStatus = null, array $site = [], ?string $error = null): WebsiteAuditReport
    {
        $site += ['https' => null, 'ssl_valid' => null, 'http_redirects_to_https' => null, 'robots_status' => $robotsStatus, 'robots_allows_home' => null, 'sitemap_status' => $sitemapStatus, 'links' => null];
        $checks = $status === 'blocked' && $pages === [] ? [] : $this->checks->run($site, $pages);

        return new WebsiteAuditReport(
            url: $url,
            finalUrl: $finalUrl,
            status: $status,
            provider: $this->key(),
            provenance: DataProvenance::Verified,
            pages: $pages,
            checks: $checks,
            scores: $this->scorer->scores($checks),
            robotsStatus: $robotsStatus,
            sitemapStatus: $sitemapStatus,
            https: $site['https'],
            sslValid: $site['ssl_valid'],
            httpRedirectsToHttps: $site['http_redirects_to_https'],
            error: $error,
        );
    }

    /** @return array{0: RobotsTxt|null, 1: string} */
    private function robots(string $origin): array
    {
        $result = $this->fetcher->get($origin.'/robots.txt', 500_000, 'text/plain,*/*;q=0.5');

        return match (true) {
            $result->ok() => [new RobotsTxt($result->body), 'found'],
            in_array($result->status, [404, 410], true) || ($result->status >= 400 && $result->status < 500) => [null, 'missing'],
            // Server error or unreachable robots.txt: crawl only the homepage (RFC 9309 says assume disallow;
            // we still audit the single URL the customer gave us).
            default => [new RobotsTxt("User-agent: *\nDisallow: /\nAllow: /$"), 'error'],
        };
    }

    private function sitemap(string $origin, ?RobotsTxt $robots): string
    {
        $candidates = array_values(array_filter(
            $robots?->sitemaps ?? [],
            fn ($s) => Normalizer::domain($s) === Normalizer::domain($origin),
        ));
        $url = $candidates[0] ?? $origin.'/sitemap.xml';
        $result = $this->fetcher->get($url, 1_000_000, 'application/xml,text/xml,*/*;q=0.5');

        if ($result->ok()) {
            return (str_contains($result->body, '<urlset') || str_contains($result->body, '<sitemapindex')) ? 'found' : 'missing';
        }

        return $result->status !== null && $result->status >= 400 && $result->status < 500 ? 'missing' : 'error';
    }

    private function httpRedirectsToHttps(string $finalUrl): ?bool
    {
        $http = preg_replace('#^https://#i', 'http://', $finalUrl);
        $result = $this->fetcher->get($http, 1024);
        if ($result->error !== null && $result->status === null) {
            return null;
        }

        return str_starts_with(strtolower($result->finalUrl), 'https://');
    }

    private function normalize(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        return preg_match('#^https?://#i', $url) ? $url : 'https://'.$url;
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);

        return strtolower(($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? ''));
    }
}
