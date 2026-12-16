<?php

namespace App\Modules\Scans\Steps;

use App\Enums\DataProvenance;
use App\Enums\Feature;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Competitor;
use App\Models\PerformanceAudit;
use App\Models\Scan;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Integrations\Contracts\PerformanceProviderInterface;
use App\Modules\Integrations\Data\PerformanceResult;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Security\UnsafeUrlException;

/**
 * PageSpeed for each configured strategy (mobile, desktop). Each request consumes the monthly PageSpeed
 * quota; identical recent requests are served from the provider-request cache by ProviderHttpClient.
 */
class FetchPageSpeedStep implements ScanStepHandler
{
    public function __construct(
        private readonly PerformanceProviderInterface $performance,
        private readonly EntitlementService $entitlements,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::FetchPageSpeed;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return $business->website_url ? [[$this->performance->key(), 'performance.audit', count($scope['strategies'] ?? ['mobile'])]] : [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $business->website_url) {
            throw new StepSkipped('no_website');
        }

        $strategies = (array) $scan->scopeValue('strategies', ['mobile']);
        $done = $scan->performanceAudits()->whereNull('competitor_id')->where('status', 'completed')->pluck('strategy')->all();
        $summary = [];

        foreach ($strategies as $strategy) {
            if (in_array($strategy, $done, true)) {
                continue;
            }
            $result = $this->analyze($scan, $business->website_url, $strategy);
            if ($result === 'quota_exceeded') {
                $summary['quota_exceeded'] = true;
                break;
            }
        }

        $audits = $scan->performanceAudits()->whereNull('competitor_id')->get();
        if ($audits->where('status', 'completed')->isEmpty()) {
            throw new StepSkipped(isset($summary['quota_exceeded']) ? 'quota_exceeded' : 'no_results', $summary);
        }

        foreach ($audits as $audit) {
            $summary[$audit->strategy] = $audit->performance_score;
        }
        $summary['field_data'] = $audits->whereNotNull('field_metrics')->isNotEmpty();

        return $summary;
    }

    /** @return 'completed'|'failed'|'quota_exceeded' */
    public function analyze(Scan $scan, string $url, string $strategy, ?Competitor $competitor = null): string
    {
        try {
            $this->entitlements->consume($scan->organization, Feature::MonthlyPagespeedRequests);
        } catch (FeatureLimitExceeded) {
            return 'quota_exceeded';
        }

        try {
            $result = $this->performance->analyze($url, $strategy, $scan->business?->locale ?? 'he');
        } catch (ProviderRequestFailed|UnsafeUrlException $e) {
            $this->entitlements->release($scan->organization, Feature::MonthlyPagespeedRequests);
            $this->store($scan, $url, $strategy, null, $competitor, $e instanceof ProviderRequestFailed ? $e->errorCode : 'unsafe_url');

            return 'failed';
        } catch (\Throwable $e) {
            $this->entitlements->release($scan->organization, Feature::MonthlyPagespeedRequests);
            throw $e;
        }

        $this->store($scan, $url, $strategy, $result, $competitor);

        return 'completed';
    }

    private function store(Scan $scan, string $url, string $strategy, ?PerformanceResult $r, ?Competitor $competitor, ?string $error = null): void
    {
        $audit = PerformanceAudit::query()->firstOrNew([
            'scan_id' => $scan->getKey(),
            'competitor_id' => $competitor?->getKey(),
            'strategy' => $strategy,
        ]);
        $audit->organization_id = $scan->organization_id;
        $audit->fill([
            'business_id' => $scan->business_id,
            'url' => mb_substr($url, 0, 2048),
            'provider' => $r?->provider ?? $this->performance->key(),
            'provenance' => $r?->provenance ?? DataProvenance::Missing,
            'status' => $r ? 'completed' : 'failed',
            'performance_score' => $r?->performanceScore,
            'accessibility_score' => $r?->accessibilityScore,
            'best_practices_score' => $r?->bestPracticesScore,
            'seo_score' => $r?->seoScore,
            'lab_metrics' => $r?->labMetrics ?: null,
            'field_metrics' => $r?->fieldMetrics,
            'field_scope' => $r?->fieldScope,
            'field_overall_category' => $r?->fieldOverallCategory,
            'lighthouse_version' => $r?->lighthouseVersion,
            'config' => ['strategy' => $strategy, 'categories' => ['performance', 'accessibility', 'best-practices', 'seo'], 'locale' => $scan->business?->locale],
            'error' => $error,
            'analyzed_at' => $r?->analyzedAt,
        ])->save();
    }
}
