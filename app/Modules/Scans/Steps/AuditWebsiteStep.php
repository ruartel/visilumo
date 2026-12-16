<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Competitor;
use App\Models\Scan;
use App\Models\WebsiteAudit;
use App\Models\WebsiteAuditFinding;
use App\Models\WebsiteAuditPage;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Data\WebsiteAuditReport;
use App\Modules\Integrations\Data\WebsiteAuditRequest;
use Illuminate\Support\Facades\DB;

/** Crawls the business website within the scan's page limit and stores pages and check results. */
class AuditWebsiteStep implements ScanStepHandler
{
    public function __construct(private readonly WebsiteAuditProviderInterface $auditor) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::AuditWebsite;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return []; // The native audit makes no paid calls.
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $business->website_url) {
            throw new StepSkipped('no_website');
        }

        $existing = $scan->websiteAudit()->first();
        if ($existing && $existing->status !== 'failed') {
            return $this->summary($existing);
        }

        $report = $this->auditor->audit(new WebsiteAuditRequest(
            url: $business->website_url,
            maxPages: (int) $scan->scopeValue('max_pages', 1),
            maxDepth: (int) $scan->scopeValue('max_depth', 2),
        ));

        $audit = $this->store($scan, $report, $existing);

        if ($report->status === 'blocked') {
            throw new StepSkipped($report->error === 'robots_disallowed' ? 'robots_disallowed' : 'unsafe_url', $this->summary($audit));
        }

        return $this->summary($audit);
    }

    /** Persists a report (also used for competitor homepage audits). */
    public function store(Scan $scan, WebsiteAuditReport $report, ?WebsiteAudit $replace = null, ?Competitor $competitor = null): WebsiteAudit
    {
        return DB::transaction(function () use ($scan, $report, $replace, $competitor) {
            $replace?->delete();

            $passed = collect($report->checks)->filter(fn ($c) => $c->status->value === 'pass')->count();
            $evaluated = collect($report->checks)->filter(fn ($c) => $c->status->points() !== null)->count();

            $audit = new WebsiteAudit([
                'business_id' => $scan->business_id,
                'scan_id' => $scan->getKey(),
                'competitor_id' => $competitor?->getKey(),
                'url' => mb_substr($report->url, 0, 2048),
                'final_url' => $report->finalUrl ? mb_substr($report->finalUrl, 0, 2048) : null,
                'status' => $report->status,
                'page_limit' => (int) $scan->scopeValue('max_pages', 1),
                'pages_crawled' => count($report->pages),
                'robots_status' => $report->robotsStatus,
                'sitemap_status' => $report->sitemapStatus,
                'https' => $report->https,
                'ssl_valid' => $report->sslValid,
                'http_redirects_to_https' => $report->httpRedirectsToHttps,
                'technical_score' => $report->scores['technical'] ?? null,
                'onpage_score' => $report->scores['onpage'] ?? null,
                'conversion_score' => $report->scores['conversion'] ?? null,
                'checks_passed' => $passed,
                'checks_total' => $evaluated,
                'summary' => ['provider' => $report->provider],
                'provenance' => $report->provenance,
                'error' => $report->error,
                'started_at' => now(),
                'finished_at' => now(),
            ]);
            $audit->organization_id = $scan->organization_id;
            $audit->save();

            foreach ($report->pages as $page) {
                $a = $page['analysis'] ?? null;
                $row = new WebsiteAuditPage([
                    'url' => $page['url'],
                    'final_url' => $page['final_url'],
                    'depth' => $page['depth'],
                    'http_status' => $page['status'],
                    'content_type' => $page['content_type'],
                    'response_ms' => $page['response_ms'],
                    'bytes' => $page['bytes'],
                    'title' => $a['title'] ?? null,
                    'meta_description' => $a['meta_description'] ?? null,
                    'h1_count' => $a['h1_count'] ?? null,
                    'canonical_url' => isset($a['canonical']) ? mb_substr((string) $a['canonical'], 0, 2048) : null,
                    'is_indexable' => $a ? ! $a['noindex'] : null,
                    'lang' => $a['lang'] ?? null,
                    'has_viewport' => $a['has_viewport'] ?? null,
                    'images' => $a['images'] ?? null,
                    'images_missing_alt' => $a['images_missing_alt'] ?? null,
                    'internal_links' => $a ? count($a['internal_links']) : null,
                    'data' => $a ? array_intersect_key($a, array_flip([
                        'headings', 'open_graph', 'structured_data', 'social', 'has_phone', 'has_email', 'whatsapp',
                        'contact_form', 'cta_count', 'has_address', 'mixed_content_count', 'word_count', 'tel_links',
                    ])) + ['contact_pages' => count($a['contact_links'] ?? [])] : null,
                    'error' => $page['error'],
                    'fetched_at' => now(),
                ]);
                $row->website_audit_id = $audit->getKey();
                $row->organization_id = $scan->organization_id;
                $row->save();
            }

            foreach ($report->checks as $check) {
                $row = new WebsiteAuditFinding([
                    'check_key' => $check->key,
                    'category' => $check->category,
                    'status' => $check->status,
                    'severity' => $check->severity,
                    'details' => $check->details ?: null,
                ]);
                $row->website_audit_id = $audit->getKey();
                $row->organization_id = $scan->organization_id;
                $row->save();
            }

            return $audit;
        });
    }

    /** @return array<string, mixed> */
    private function summary(WebsiteAudit $audit): array
    {
        return [
            'status' => $audit->status,
            'pages' => $audit->pages_crawled,
            'technical' => $audit->technical_score,
            'onpage' => $audit->onpage_score,
            'conversion' => $audit->conversion_score,
            'provenance' => $audit->provenance?->value,
        ];
    }
}
