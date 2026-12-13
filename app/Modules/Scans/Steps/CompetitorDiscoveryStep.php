<?php

namespace App\Modules\Scans\Steps;

use App\Enums\CompetitorStatus;
use App\Enums\Feature;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Competitor;
use App\Models\Scan;
use App\Modules\Billing\EntitlementService;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;

/**
 * Suggests competitors from (a) domains that repeatedly outrank or appear next to the business in
 * this scan's search results and (b) listings in the same category and city. Suggestions are
 * stored with status "suggested" and are never tracked until the user accepts them.
 */
class CompetitorDiscoveryStep implements ScanStepHandler
{
    public function __construct(
        private readonly BusinessDataProviderInterface $listings,
        private readonly EntitlementService $entitlements,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::CompetitorDiscovery;
    }

    public function plannedCalls(Business $business): array
    {
        return [[$this->listings->key(), 'business.find', 1]];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $this->entitlements->enabled($business->organization, Feature::CompetitorMonitoring)) {
            throw new StepSkipped('not_in_plan');
        }

        if ($scan->discoveredCompetitors()->exists()) {
            return ['suggested' => $scan->discoveredCompetitors()->count()];
        }

        $max = (int) config('visilumo.scans.max_competitor_suggestions', 5);
        $existing = $business->competitors()->get(['domain', 'website_url', 'provider_id', 'name']);
        $knownDomains = array_filter(array_merge(
            [$business->domain()],
            $existing->map(fn (Competitor $c) => $c->domain ?? Normalizer::domain($c->website_url))->all(),
            config('visilumo.scans.competitor_excluded_domains', []),
        ));
        $knownProviderIds = array_filter(array_merge([$business->identity_provider_id], $existing->pluck('provider_id')->all()));

        $suggestions = array_merge(
            $this->fromSearch($scan, $knownDomains),
            $this->fromListings($business, $knownProviderIds),
        );
        usort($suggestions, fn ($a, $b) => $b['discovery_score'] <=> $a['discovery_score']);

        $created = 0;
        foreach (array_slice($suggestions, 0, $max) as $suggestion) {
            $competitor = new Competitor($suggestion + [
                'source' => 'discovered',
                'status' => CompetitorStatus::Suggested,
                'is_active' => false,
            ]);
            $competitor->business()->associate($business);
            $competitor->discovered_in_scan_id = $scan->getKey();
            $competitor->organization_id = $business->organization_id;
            $competitor->save();
            $created++;
        }

        return ['suggested' => $created, 'candidates_considered' => count($suggestions)];
    }

    /**
     * @param  list<string>  $excluded
     * @return list<array<string, mixed>>
     */
    private function fromSearch(Scan $scan, array $excluded): array
    {
        $results = $scan->keywordResults()->get();
        $checked = $results->count();
        if ($checked === 0) {
            return [];
        }

        $stats = [];
        foreach ($results as $result) {
            foreach (array_values($result->top_domains ?? []) as $index => $domain) {
                $domain = Normalizer::domain($domain);
                if (! $domain || $this->isExcluded($domain, $excluded)) {
                    continue;
                }
                $stats[$domain]['keywords'][] = $result->keyword;
                $stats[$domain]['best'] = min($stats[$domain]['best'] ?? PHP_INT_MAX, $index + 1);
            }
        }

        $minAppearances = $checked >= 3 ? 2 : 1;
        $out = [];
        foreach ($stats as $domain => $stat) {
            $appearances = count(array_unique($stat['keywords']));
            if ($appearances < $minAppearances) {
                continue;
            }
            $score = (int) min(100, round(70 * $appearances / $checked + 30 * (11 - min(10, $stat['best'])) / 10));
            $out[] = [
                'name' => $domain,
                'website_url' => 'https://'.$domain,
                'domain' => $domain,
                'discovery_score' => $score,
                'discovery_reasons' => [
                    'source' => 'search',
                    'appearances' => $appearances,
                    'keywords_checked' => $checked,
                    'best_position' => $stat['best'],
                    'sample_keywords' => array_slice(array_values(array_unique($stat['keywords'])), 0, 3),
                ],
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $knownProviderIds
     * @return list<array<string, mixed>>
     */
    private function fromListings(Business $business, array $knownProviderIds): array
    {
        $city = $business->primaryLocation()->value('city') ?? ($business->service_areas[0] ?? null);
        if (! $business->category || ! $city) {
            return [];
        }

        $profiles = $this->listings->findBusinesses(new BusinessLookup(
            name: $business->category,
            city: $city,
            countryCode: $business->country_code ?? 'IL',
            locale: $business->locale,
            category: $business->category,
            limit: 5,
        ));

        $out = [];
        foreach ($profiles as $profile) {
            if (in_array($profile->providerId, $knownProviderIds, true)) {
                continue;
            }
            // Likely the business itself or one of its own branches.
            if (Normalizer::nameSimilarity($profile->name, $business->name) >= 0.8) {
                continue;
            }
            $domain = Normalizer::domain($profile->websiteUrl);
            $reviews = (int) ($profile->reviewCount ?? 0);
            $out[] = [
                'name' => mb_substr($profile->name, 0, 255),
                'website_url' => $profile->websiteUrl,
                'domain' => $domain,
                'provider' => $profile->provider,
                'provider_id' => $profile->providerId,
                'rating' => $profile->rating,
                'review_count' => $profile->reviewCount,
                'discovery_score' => (int) min(100, 40 + min(40, $reviews) + (int) round(($profile->rating ?? 0) * 4)),
                'discovery_reasons' => [
                    'source' => 'listing',
                    'category' => $business->category,
                    'city' => $city,
                    'provenance' => $profile->provenance->value,
                ],
            ];
        }

        return $out;
    }

    /** @param list<string> $excluded */
    private function isExcluded(string $domain, array $excluded): bool
    {
        foreach ($excluded as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }
}
