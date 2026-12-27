<?php

namespace App\Modules\Competitors;

use App\Enums\CompetitorStatus;
use App\Enums\KeywordIntent;
use App\Enums\SearchResultType;
use App\Models\Business;
use App\Models\Competitor;
use App\Models\Scan;
use App\Models\SearchResult;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Contracts\CompetitorDiscoveryProviderInterface;
use App\Modules\Integrations\Data\CompetitorDiscoveryRequest;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;

/**
 * Suggests competitors from two sources: (1) search overlap — domains/listings that appear for the same
 * keywords in this scan's organic and local-pack results — and (2) businesses of the same category in
 * the same area from the listings provider. Candidates are merged, the business itself, directories and
 * anything already known (including competitors the user rejected) are excluded, and each one gets an
 * explainable relevance score. Suggestions are never monitored until the user confirms them.
 */
class CompetitorDiscoveryService
{
    public const MIN_RELEVANCE = 40;

    public function __construct(
        private readonly CompetitorDiscoveryProviderInterface $provider,
        private readonly RelevanceScorer $scorer,
    ) {}

    /** @return array{suggested: int, considered: int, listing_error: string|null} */
    public function discover(Scan $scan, Business $business): array
    {
        $excludedDomains = array_merge($business->ownedDomains(), (array) config('visilumo.scans.competitor_excluded_domains', []), (array) config('visilumo.scans.directory_domains', []));
        $known = $business->competitors()->get(['id', 'domain', 'website_url', 'provider_id', 'name', 'status']);
        $knownDomains = $known->map(fn (Competitor $c) => $c->domain ?? Normalizer::domain($c->website_url))->filter()->all();
        $knownIds = array_filter(array_merge([$business->identity_provider_id], $known->pluck('provider_id')->all()));
        $knownNames = $known->pluck('name')->all();

        $candidates = $this->fromSearch($scan, $excludedDomains);
        $listingError = null;
        try {
            foreach ($this->fromListings($business) as $candidate) {
                $this->merge($candidates, $candidate);
            }
        } catch (ProviderRequestFailed|ApiCallBlocked|ProviderNotConfigured $e) {
            $listingError = $e instanceof ProviderRequestFailed ? $e->errorCode : 'api_blocked';
        }

        $checked = $scan->searchQueries()->where('status', 'completed')->count();
        $serviceKeywords = $scan->searchQueries()->where('status', 'completed')->where('intent', KeywordIntent::Service->value)->count();
        $city = $business->primaryLocation()->value('city');

        $scored = [];
        foreach ($candidates as $c) {
            $domain = $c['domain'];
            if (($domain && ($this->isExcluded($domain, $excludedDomains) || in_array($domain, $knownDomains, true)))
                || ($c['provider_id'] && in_array($c['provider_id'], $knownIds, true))
                || Normalizer::nameSimilarity($c['name'], $business->name) >= 0.8
                || collect($knownNames)->contains(fn ($n) => Normalizer::nameSimilarity($n, $c['name']) >= 0.9)) {
                continue;
            }

            $relevance = $this->scorer->score([
                'business_category' => $business->category,
                'candidate_categories' => $c['categories'],
                'business_services' => $business->services ?? [],
                'service_keyword_hits' => $checked > 0 ? count($c['service_keywords']) : null,
                'service_keywords' => $serviceKeywords,
                'distance_km' => $c['distance_km'],
                'same_area' => $c['city'] && $city ? Normalizer::keyword($c['city']) === Normalizer::keyword($city) : null,
                'keyword_appearances' => $checked > 0 ? count($c['keywords']) : null,
                'keywords_checked' => $checked,
            ]);
            if ($relevance['score'] === null || $relevance['score'] < (int) config('visilumo.competitors.min_relevance', self::MIN_RELEVANCE)) {
                continue;
            }
            $c['relevance'] = $relevance;
            $scored[] = $c;
        }

        usort($scored, fn ($a, $b) => $b['relevance']['score'] <=> $a['relevance']['score']);
        $max = (int) config('visilumo.scans.max_competitor_suggestions', 5);

        $created = 0;
        foreach (array_slice($scored, 0, $max) as $c) {
            $competitor = new Competitor([
                'name' => mb_substr($c['name'], 0, 255),
                'category' => $c['categories'][0] ?? null,
                'website_url' => $c['website_url'],
                'domain' => $c['domain'],
                'provider' => $c['provider'],
                'provider_id' => $c['provider_id'],
                'source' => 'discovered',
                'status' => CompetitorStatus::Suggested,
                'is_active' => false,
                'monitoring_enabled' => false,
                'relevance_score' => $c['relevance']['score'],
                'relevance_breakdown' => [
                    'sources' => array_values(array_unique($c['sources'])),
                    'factors' => $c['relevance']['factors'],
                    'sample_keywords' => array_slice(array_values(array_unique($c['keywords'])), 0, 3),
                ],
            ]);
            $competitor->business()->associate($business);
            $competitor->discovered_in_scan_id = $scan->getKey();
            $competitor->organization_id = $business->organization_id;
            $competitor->save();
            $created++;
        }

        return ['suggested' => $created, 'considered' => count($candidates), 'listing_error' => $listingError];
    }

    /**
     * @param  list<string>  $excluded
     * @return array<string, array<string, mixed>>
     */
    private function fromSearch(Scan $scan, array $excluded): array
    {
        $rows = SearchResult::query()
            ->join('search_queries', 'search_queries.id', '=', 'search_results.search_query_id')
            ->where('search_queries.scan_id', $scan->getKey())
            ->where('search_results.is_business', false)
            ->whereIn('search_results.result_type', [SearchResultType::Organic->value, SearchResultType::LocalPack->value])
            ->where(fn ($q) => $q->where('search_results.result_type', SearchResultType::LocalPack->value)->orWhere('search_results.position', '<=', 10))
            ->get(['search_results.*', 'search_queries.keyword as q_keyword', 'search_queries.intent as q_intent']);

        $candidates = [];
        foreach ($rows as $row) {
            $domain = Normalizer::domain($row->domain ?: $row->url);
            if ($domain && $this->isExcluded($domain, $excluded)) {
                continue;
            }
            $this->merge($candidates, [
                'name' => $row->result_type === SearchResultType::LocalPack ? (string) $row->title : ($domain ?? (string) $row->title),
                'domain' => $domain,
                'website_url' => $domain ? 'https://'.$domain : null,
                'provider' => null,
                'provider_id' => null,
                'categories' => [],
                'distance_km' => null,
                'city' => null,
                'sources' => [$row->result_type === SearchResultType::LocalPack ? 'local_pack' : 'search'],
                'keywords' => [$row->q_keyword],
                'service_keywords' => $row->q_intent === KeywordIntent::Service->value ? [$row->q_keyword] : [],
            ]);
        }

        return $candidates;
    }

    /** @return list<array<string, mixed>> */
    private function fromListings(Business $business): array
    {
        $location = $business->primaryLocation()->first();
        if (! $business->category) {
            return [];
        }

        $found = $this->provider->discover(new CompetitorDiscoveryRequest(
            category: $business->category,
            city: $location?->city,
            countryCode: $business->country_code ?? 'IL',
            locale: $business->locale,
            services: $business->services ?? [],
            serviceAreas: $business->service_areas ?? [],
            latitude: $location?->latitude !== null ? (float) $location->latitude : null,
            longitude: $location?->longitude !== null ? (float) $location->longitude : null,
            limit: 10,
        ));

        return array_map(fn ($c) => [
            'name' => $c->name,
            'domain' => Normalizer::domain($c->websiteUrl),
            'website_url' => $c->websiteUrl,
            'provider' => $c->provider,
            'provider_id' => $c->providerId,
            'categories' => $c->categories,
            'distance_km' => $c->distanceKm,
            'city' => $c->city,
            'sources' => ['listing'],
            'keywords' => [],
            'service_keywords' => [],
        ], $found);
    }

    /**
     * Merges by domain, provider id or near-identical name.
     *
     * @param  array<string, array<string, mixed>>  $candidates
     * @param  array<string, mixed>  $candidate
     */
    private function merge(array &$candidates, array $candidate): void
    {
        foreach ($candidates as $key => $existing) {
            $same = ($candidate['domain'] && $existing['domain'] === $candidate['domain'])
                || ($candidate['provider_id'] && $existing['provider_id'] === $candidate['provider_id'])
                || Normalizer::nameSimilarity($existing['name'], $candidate['name']) >= 0.9;
            if ($same) {
                foreach (['sources', 'keywords', 'service_keywords', 'categories'] as $list) {
                    $candidates[$key][$list] = array_values(array_unique(array_merge($existing[$list], $candidate[$list])));
                }
                foreach (['domain', 'website_url', 'provider', 'provider_id', 'distance_km', 'city'] as $field) {
                    $candidates[$key][$field] ??= $candidate[$field];
                }

                return;
            }
        }
        $candidates[$candidate['domain'] ?? $candidate['provider_id'] ?? md5($candidate['name'])] = $candidate;
    }

    /** @param list<string> $excluded */
    private function isExcluded(string $domain, array $excluded): bool
    {
        foreach ($excluded as $blocked) {
            if ($blocked && ($domain === $blocked || str_ends_with($domain, '.'.$blocked))) {
                return true;
            }
        }

        return false;
    }
}
