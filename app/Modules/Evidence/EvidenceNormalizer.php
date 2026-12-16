<?php

namespace App\Modules\Evidence;

use App\Enums\DataAvailability as A;
use App\Enums\DataProvenance as P;
use App\Enums\KeywordIntent;
use App\Models\Business;
use App\Models\Scan;
use App\Models\ScanResult;
use App\Modules\Discovery\Support\Normalizer;

/**
 * Turns raw scan evidence (search queries, website audit, PageSpeed, listing) into normalized metrics
 * in scan_results, each with availability and provenance. Facts only: interpretation happens in the
 * findings engine and the score calculator.
 */
class EvidenceNormalizer
{
    public function __construct(private readonly EvidenceWriter $evidence) {}

    public function normalize(Scan $scan, Business $business): int
    {
        $this->search($scan);
        $this->website($scan, $business);
        $this->performance($scan, $business);
        $this->profile($scan, $business);
        $this->consistency($scan, $business);

        return $scan->results()->count();
    }

    private function search(Scan $scan): void
    {
        $queries = $scan->searchQueries()->where('status', 'completed')->get();
        $put = fn (string $metric, mixed $value) => $this->evidence->put(
            $scan, 'search', $metric, $value,
            $queries->isEmpty() ? A::NotCollected : A::Available,
            $queries->first()?->provenance ?? P::Missing,
            ['provider' => $queries->first()?->provider, 'evidence_ref' => 'search_queries:scan:'.$scan->getKey()],
        );

        $found = $queries->whereNotNull('organic_position');
        $branded = $queries->where('intent', KeywordIntent::Branded);
        $withPack = $queries->where('local_pack_count', '>', 0);

        $put('search.keywords_checked', $queries->count());
        $put('search.organic_found', $found->count());
        $put('search.organic_top3', $found->where('organic_position', '<=', 3)->count());
        $put('search.organic_top10', $found->where('organic_position', '<=', 10)->count());
        $put('search.average_position', $found->isNotEmpty() ? round($found->avg('organic_position'), 1) : null);
        $put('search.local_pack_shown', $withPack->count());
        $put('search.local_pack_present', $withPack->whereNotNull('local_pack_position')->count());
        $put('search.branded_checked', $branded->count());
        $put('search.branded_top3', $branded->filter(fn ($q) => $q->organic_position !== null && $q->organic_position <= 3)->count());
    }

    private function website(Scan $scan, Business $business): void
    {
        $audit = $scan->websiteAudit()->with('checks')->first();
        $meta = ['provider' => $audit?->summary['provider'] ?? null, 'source_url' => $audit?->final_url ?? $audit?->url, 'evidence_ref' => $audit ? 'website_audits:'.$audit->getKey() : null];
        $availability = match (true) {
            ! $business->website_url => A::NotApplicable,
            ! $audit => A::NotCollected,
            in_array($audit->status, ['failed', 'blocked'], true) && $audit->pages_crawled === 0 => A::ProviderUnavailable,
            default => A::Available,
        };
        $provenance = $audit?->provenance ?? P::Missing;

        foreach (['technical_score', 'onpage_score', 'conversion_score', 'https', 'ssl_valid', 'pages_crawled'] as $field) {
            $value = $audit?->{$field};
            $this->evidence->put($scan, 'website', 'website.'.$field, $value, $availability === A::Available && $value === null ? A::NotCollected : $availability, $provenance, $meta);
        }
        $this->evidence->put($scan, 'website', 'website.sitemap', $audit?->sitemap_status ? $audit->sitemap_status === 'found' : null, $availability === A::Available && $audit?->sitemap_status && $audit->sitemap_status !== 'error' ? A::Available : ($availability === A::Available ? A::NotCollected : $availability), $provenance, $meta);

        foreach ($audit?->checks ?? [] as $check) {
            $points = $check->status->points();
            $this->evidence->put($scan, 'website', 'check.'.$check->check_key, $check->status->value, $points === null ? ($check->status->value === 'not_applicable' ? A::NotApplicable : A::NotCollected) : A::Available, $provenance, $meta);
        }
    }

    private function performance(Scan $scan, Business $business): void
    {
        foreach (['mobile', 'desktop'] as $strategy) {
            $audit = $scan->performanceAudits()->whereNull('competitor_id')->where('strategy', $strategy)->first();
            $availability = match (true) {
                ! $business->website_url => A::NotApplicable,
                ! $audit => A::NotCollected,
                $audit->status !== 'completed' => A::ProviderUnavailable,
                default => A::Available,
            };
            $meta = ['provider' => $audit?->provider, 'source_url' => $audit?->url, 'evidence_ref' => $audit ? 'performance_audits:'.$audit->getKey() : null, 'collected_at' => $audit?->analyzed_at];
            $provenance = $audit?->provenance ?? P::Missing;

            $this->evidence->put($scan, 'performance', "performance.{$strategy}.score", $audit?->performance_score, $availability === A::Available && $audit?->performance_score === null ? A::NotCollected : $availability, $provenance, $meta);
            $this->evidence->put($scan, 'performance', "performance.{$strategy}.lab_lcp_ms", $audit?->lab_metrics['lcp_ms'] ?? null, $availability === A::Available && ($audit?->lab_metrics['lcp_ms'] ?? null) === null ? A::NotCollected : $availability, $provenance, $meta);
            // Field data is often unavailable for small sites: that is "missing", not bad.
            $field = $audit?->field_overall_category;
            $this->evidence->put($scan, 'performance', "performance.{$strategy}.field_category", $field, $availability === A::Available ? ($field ? A::Available : A::Missing) : $availability, $provenance, $meta + ['confidence' => $audit?->field_scope === 'origin' ? 60 : 90]);
        }
    }

    private function profile(Scan $scan, Business $business): void
    {
        $location = $business->primaryLocation()->first();
        $fields = [
            'profile.business.phone' => $business->phone,
            'profile.business.website' => $business->website_url,
            'profile.business.address' => $location?->address_line ?? $location?->city,
            'profile.business.category' => $business->category,
            'profile.business.description' => $business->description,
            'profile.business.services' => $business->services ? count($business->services) : null,
        ];
        foreach ($fields as $metric => $value) {
            $this->evidence->put($scan, 'profile', $metric, $value !== null && $value !== '', A::Available, P::Verified, ['provider' => 'user', 'confidence' => 100]);
        }
    }

    private function consistency(Scan $scan, Business $business): void
    {
        $listing = fn (string $metric) => ScanResult::query()->where('scan_id', $scan->getKey())->where('subject', 'business')->where('metric', $metric)->first();
        $found = $listing('listing.found');
        $hasListing = $found && $found->availability === A::Available && $found->value === true;
        $provenance = $found?->provenance ?? P::Missing;

        $compare = function (string $metric, ?string $ours, ?ScanResult $theirs, callable $same) use ($scan, $hasListing, $provenance) {
            if (! $hasListing || $ours === null || $ours === '' || ! $theirs || $theirs->availability !== A::Available) {
                $this->evidence->put($scan, 'consistency', $metric, null, A::NotCollected, $provenance);

                return;
            }
            $this->evidence->put($scan, 'consistency', $metric, (bool) $same($ours, (string) $theirs->value), A::Available, $provenance, ['provider' => $theirs->provider, 'expires_at' => $theirs->expires_at]);
        };

        $compare('consistency.phone', $business->phone, $listing('listing.phone'), fn ($a, $b) => Normalizer::phone($a) === Normalizer::phone($b));
        $compare('consistency.website', $business->website_url, $listing('listing.website'), fn ($a, $b) => Normalizer::domain($a) === Normalizer::domain($b));
        $compare('consistency.name', $business->name, $listing('listing.name'), fn ($a, $b) => Normalizer::nameSimilarity($a, $b) >= 0.85);
    }
}
