<?php

namespace App\Modules\Scans\Steps;

use App\Enums\CompetitorStatus;
use App\Enums\DataAvailability as A;
use App\Enums\DataProvenance;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Competitor;
use App\Models\CompetitorSnapshot;
use App\Models\Scan;
use App\Models\SearchResult;
use App\Modules\Evidence\EvidenceWriter;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Contracts\PerformanceProviderInterface;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Data\WebsiteAuditRequest;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use Illuminate\Support\Collection;

/**
 * Collects the same, comparable metrics for each confirmed, monitored competitor: listing rating and
 * review count, search appearances in this scan, homepage audit and (optionally) mobile PageSpeed.
 * A metric that cannot be collected is stored as unavailable, never as zero.
 */
class CollectCompetitorMetricsStep implements ScanStepHandler
{
    public function __construct(
        private readonly BusinessDataProviderInterface $listings,
        private readonly WebsiteAuditProviderInterface $auditor,
        private readonly AuditWebsiteStep $audits,
        private readonly FetchPageSpeedStep $pagespeed,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::CollectCompetitorMetrics;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        if (! ($scope['competitors'] ?? false)) {
            return [];
        }
        $competitors = $this->competitors($business, $scope);
        $calls = [[$this->listings->key(), 'business.get', $competitors->whereNotNull('provider_id')->count()]];
        if ($scope['competitor_pagespeed'] ?? false) {
            $calls[] = [app(PerformanceProviderInterface::class)->key(), 'performance.audit', $competitors->whereNotNull('website_url')->count()];
        }

        return $calls;
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $scan->scopeValue('competitors', false)) {
            throw new StepSkipped('not_in_plan');
        }
        $competitors = $this->competitors($business, $scan->scope ?? []);
        if ($competitors->isEmpty()) {
            throw new StepSkipped('no_competitors');
        }

        $checked = $scan->searchQueries()->where('status', 'completed')->count();
        $collected = 0;
        foreach ($competitors as $competitor) {
            if (CompetitorSnapshot::query()->where('scan_id', $scan->getKey())->where('competitor_id', $competitor->getKey())->exists()) {
                $collected++;

                continue;
            }
            $this->collect($scan, $competitor, $checked);
            $collected++;
        }

        return ['competitors' => $collected];
    }

    private function collect(Scan $scan, Competitor $competitor, int $keywordsChecked): void
    {
        $availability = [];
        $provenance = DataProvenance::Verified;

        // Listing data (same provider as the business listing only, so values are comparable).
        $rating = $reviews = $completeness = null;
        $expires = null;
        if ($competitor->provider_id && $competitor->provider === $this->listings->key()) {
            try {
                $profile = $this->listings->getBusiness($competitor->provider_id, $scan->business?->locale ?? 'he');
                if ($profile) {
                    $rating = $profile->rating;
                    $reviews = $profile->reviewCount;
                    $fields = [$profile->address, $profile->phone, $profile->websiteUrl, $profile->category, $profile->openingHours];
                    $completeness = (int) round(100 * count(array_filter($fields, fn ($v) => $v !== null && $v !== [])) / count($fields));
                    $provenance = $profile->provenance;
                    $expires = EvidenceWriter::placesExpiry($profile->provider);
                }
                $availability['listing'] = $profile ? A::Available->value : A::Missing->value;
            } catch (ProviderRequestFailed) {
                $availability['listing'] = A::ProviderUnavailable->value;
            }
        } else {
            $availability['listing'] = A::NotCollected->value;
        }

        // Search appearances in this scan (organic top results and local pack), matched to the competitor.
        $appearances = null;
        $average = null;
        if ($keywordsChecked > 0) {
            $rows = SearchResult::query()
                ->join('search_queries', 'search_queries.id', '=', 'search_results.search_query_id')
                ->where('search_queries.scan_id', $scan->getKey())
                ->where('search_results.competitor_id', $competitor->getKey())
                ->where('search_results.result_type', 'organic')
                ->get(['search_results.position', 'search_queries.id as qid']);
            $appearances = $rows->unique('qid')->count();
            $average = $rows->isNotEmpty() ? round($rows->groupBy('qid')->map(fn ($g) => $g->min('position'))->avg(), 1) : null;
            $availability['search'] = A::Available->value;
        } else {
            $availability['search'] = A::NotCollected->value;
        }

        // Homepage audit and PageSpeed.
        $auditScore = null;
        $performance = null;
        if ($competitor->website_url) {
            $report = $this->auditor->audit(new WebsiteAuditRequest($competitor->website_url, (int) config('visilumo.scans.competitor_audit_pages', 1), 0, false));
            $audit = $this->audits->store($scan, $report, null, $competitor);
            $auditScore = $audit->overallScore();
            $availability['audit'] = $auditScore !== null ? A::Available->value : A::ProviderUnavailable->value;
            if ($report->provenance === DataProvenance::Simulated) {
                $provenance = DataProvenance::Simulated;
            }

            if ($scan->scopeValue('competitor_pagespeed', false)) {
                $status = $this->pagespeed->analyze($scan, $competitor->website_url, 'mobile', $competitor);
                $performance = $status === 'completed'
                    ? $scan->performanceAudits()->where('competitor_id', $competitor->getKey())->where('strategy', 'mobile')->value('performance_score')
                    : null;
                $availability['performance'] = match ($status) {
                    'completed' => A::Available->value, 'quota_exceeded' => A::NotCollected->value, default => A::ProviderUnavailable->value,
                };
            } else {
                $availability['performance'] = A::NotCollected->value;
            }
        } else {
            $availability['audit'] = $availability['performance'] = A::NotApplicable->value;
        }

        $snapshot = new CompetitorSnapshot([
            'competitor_id' => $competitor->getKey(),
            'business_id' => $scan->business_id,
            'scan_id' => $scan->getKey(),
            'rating' => $rating,
            'review_count' => $reviews,
            'search_appearances' => $appearances,
            'keywords_checked' => $keywordsChecked ?: null,
            'average_position' => $average,
            'performance_score' => $performance,
            'audit_score' => $auditScore,
            'completeness' => $completeness,
            'availability' => $availability,
            'provenance' => $provenance,
            'provider_data_expires_at' => $expires,
            'collected_at' => now(),
        ]);
        $snapshot->organization_id = $scan->organization_id;
        $snapshot->save();

        if ($rating !== null || $reviews !== null) {
            $competitor->forceFill(['rating' => $expires ? null : $rating, 'review_count' => $expires ? null : $reviews])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return Collection<int, Competitor>
     */
    private function competitors(Business $business, array $scope): Collection
    {
        $limit = $scope['max_competitors'] ?? null;

        return $business->competitors()
            ->where('status', CompetitorStatus::Active->value)
            ->where('monitoring_enabled', true)
            ->orderByDesc('relevance_score')
            ->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit((int) $limit))
            ->get();
    }
}
