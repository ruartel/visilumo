<?php

namespace App\Modules\Scans\Steps;

use App\Enums\Feature;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;
use App\Models\WebsiteAudit;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Security\UnsafeUrlException;
use Throwable;

/** Technical audit of the business website (performance, SEO, accessibility, best practices). */
class WebsiteAuditStep implements ScanStepHandler
{
    public function __construct(
        private readonly WebsiteAuditProviderInterface $audits,
        private readonly EntitlementService $entitlements,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::WebsiteAudit;
    }

    public function plannedCalls(Business $business): array
    {
        return $business->website_url ? [[$this->audits->key(), 'website.audit', 1]] : [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $business->website_url) {
            throw new StepSkipped('no_website');
        }

        $existing = $scan->websiteAudit()->first();
        if ($existing) {
            return $this->summary($existing);
        }

        try {
            $this->entitlements->consume($business->organization, Feature::MonthlyWebsiteAudits);
        } catch (FeatureLimitExceeded) {
            throw new StepSkipped('quota_exhausted');
        }

        $strategy = (string) config('visilumo.scans.website_strategy', 'mobile');

        try {
            $result = $this->audits->audit($business->website_url, $strategy, $business->locale);
        } catch (UnsafeUrlException) {
            $this->entitlements->release($business->organization, Feature::MonthlyWebsiteAudits);
            throw new StepSkipped('unsafe_url');
        } catch (Throwable $e) {
            // Failed or transient (retried later, which consumes again): give this attempt's quota back.
            $this->entitlements->release($business->organization, Feature::MonthlyWebsiteAudits);
            throw $e;
        }

        $audit = new WebsiteAudit([
            'business_id' => $business->getKey(),
            'url' => mb_substr($result->url, 0, 2048),
            'strategy' => $result->strategy,
            'provider' => $result->provider,
            'provenance' => $result->provenance,
            'performance_score' => $result->performanceScore,
            'seo_score' => $result->seoScore,
            'accessibility_score' => $result->accessibilityScore,
            'best_practices_score' => $result->bestPracticesScore,
            'metrics' => $result->metrics ?: null,
        ]);
        $audit->scan()->associate($scan);
        $audit->organization_id = $scan->organization_id;
        $audit->save();

        return $this->summary($audit);
    }

    /** @return array<string, mixed> */
    private function summary(WebsiteAudit $audit): array
    {
        return $audit->categoryScores() + ['strategy' => $audit->strategy, 'provenance' => $audit->provenance->value];
    }
}
