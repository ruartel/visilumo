<?php

namespace App\Modules\Evidence;

use App\Enums\DataAvailability as A;
use App\Enums\FindingEffort as E;
use App\Enums\FindingSeverity as S;
use App\Enums\FindingStatus;
use App\Models\Business;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\ScanResult;
use Illuminate\Support\Collection;

/**
 * Deterministic, rule-based findings from normalized evidence (no AI; AI recommendations are Phase 3).
 * A rule fires only on AVAILABLE evidence: missing data never produces a negative finding, except the
 * explicit "could not be checked" rules. Texts live in lang/{he,en}/findings.php and never promise rankings.
 */
class FindingsEngine
{
    /** @var Collection<string, ScanResult> */
    private Collection $facts;

    public function generate(Scan $scan, Business $business): int
    {
        $this->facts = ScanResult::query()->where('scan_id', $scan->getKey())->where('subject', 'business')->get()->keyBy('metric');
        $found = [];
        $add = function (string $rule, string $category, S $severity, E $effort, array $params = [], array $metrics = []) use (&$found) {
            $found[$rule] = compact('category', 'severity', 'effort', 'params', 'metrics');
        };

        // Listing / profile
        $listing = $this->facts->get('listing.found');
        if (! $business->identity_provider_id) {
            $add('no_listing_linked', 'profile', S::High, E::Low);
        } elseif ($listing && $listing->availability === A::Missing) {
            $add('listing_not_found', 'profile', S::High, E::Medium, metrics: ['listing.found']);
        } elseif ($this->available('listing.found')) {
            $missing = collect(['listing.phone', 'listing.website', 'listing.address', 'listing.category', 'listing.opening_hours'])
                ->filter(fn ($m) => $this->facts->get($m)?->availability === A::Missing);
            if ($missing->isNotEmpty()) {
                $add('listing_incomplete', 'profile', S::Medium, E::Low, ['count' => $missing->count()], $missing->values()->all());
            }
        }
        if ($this->value('profile.business.description') === false || $this->value('profile.business.services') === false) {
            $add('business_profile_incomplete', 'profile', S::Low, E::Low, metrics: ['profile.business.description', 'profile.business.services']);
        }

        // Website
        if (! $business->website_url) {
            $add('no_website', 'website', S::High, E::High);
        } else {
            $check = fn (string $key) => $this->available('check.'.$key) ? $this->value('check.'.$key) : null;
            if ($check('http_status') === 'fail') {
                $add('website_unreachable', 'website', S::Critical, E::Medium, metrics: ['check.http_status']);
            }
            if ($check('https') === 'fail') {
                $add('no_https', 'website', S::High, E::Medium, metrics: ['check.https']);
            }
            if ($check('ssl_valid') === 'fail') {
                $add('ssl_invalid', 'website', S::Critical, E::Low, metrics: ['check.ssl_valid']);
            }
            if ($check('homepage_indexable') === 'fail' || $check('robots_allows_homepage') === 'fail') {
                $add('not_indexable', 'website', S::Critical, E::Low, metrics: ['check.homepage_indexable', 'check.robots_allows_homepage']);
            }
            if ($check('title') === 'fail') {
                $add('missing_title', 'website', S::High, E::Low, metrics: ['check.title']);
            }
            if ($check('meta_description') === 'fail') {
                $add('missing_meta_description', 'website', S::Medium, E::Low, metrics: ['check.meta_description']);
            }
            if ($check('h1') === 'fail') {
                $add('missing_h1', 'website', S::Medium, E::Low, metrics: ['check.h1']);
            }
            if ($check('viewport') === 'fail') {
                $add('no_viewport', 'website', S::High, E::Medium, metrics: ['check.viewport']);
            }
            if ($check('structured_data') === 'warn') {
                $add('no_structured_data', 'website', S::Medium, E::Medium, metrics: ['check.structured_data']);
            }
            if ($check('sitemap') === 'warn') {
                $add('no_sitemap', 'website', S::Medium, E::Low, metrics: ['check.sitemap']);
            }
            if ($check('broken_internal_links') === 'fail') {
                $add('broken_links', 'website', S::Medium, E::Medium, metrics: ['check.broken_internal_links']);
            }
            if ($check('mixed_content') === 'fail') {
                $add('mixed_content', 'website', S::Medium, E::Low, metrics: ['check.mixed_content']);
            }
            if ($check('phone_visible') === 'fail') {
                $add('no_phone_on_website', 'conversion', S::High, E::Low, metrics: ['check.phone_visible']);
            } elseif ($check('click_to_call') === 'warn') {
                $add('no_click_to_call', 'conversion', S::Medium, E::Low, metrics: ['check.click_to_call']);
            }
            if ($check('whatsapp') === 'warn') {
                $add('no_whatsapp', 'conversion', S::Low, E::Low, metrics: ['check.whatsapp']);
            }
            if ($check('contact_form') === 'warn' && $check('contact_page') === 'warn') {
                $add('no_contact_option', 'conversion', S::Medium, E::Medium, metrics: ['check.contact_form', 'check.contact_page']);
            }
            if ($check('call_to_action') === 'fail') {
                $add('no_call_to_action', 'conversion', S::Medium, E::Low, metrics: ['check.call_to_action']);
            }

            $mobile = $this->available('performance.mobile.score') ? (int) $this->value('performance.mobile.score') : null;
            if ($mobile !== null && $mobile < 50) {
                $add('slow_mobile', 'performance', S::High, E::Medium, ['score' => $mobile], ['performance.mobile.score']);
            } elseif ($mobile !== null && $mobile < 90) {
                $add('improve_mobile_speed', 'performance', S::Low, E::Medium, ['score' => $mobile], ['performance.mobile.score']);
            }
            if ($this->available('performance.mobile.field_category') && $this->value('performance.mobile.field_category') === 'SLOW') {
                $add('slow_for_real_users', 'performance', S::High, E::High, metrics: ['performance.mobile.field_category']);
            }
        }

        // Search
        if ($this->available('search.keywords_checked') && (int) $this->value('search.keywords_checked') > 0) {
            $checked = (int) $this->value('search.keywords_checked');
            $brandedChecked = (int) $this->value('search.branded_checked');
            if ($brandedChecked > 0 && (int) $this->value('search.branded_top3') === 0) {
                $add('brand_not_top3', 'search', S::High, E::Medium, metrics: ['search.branded_checked', 'search.branded_top3']);
            }
            $top10 = (int) $this->value('search.organic_top10');
            if ($checked - $brandedChecked > 0 && $top10 / $checked < 0.3) {
                $add('low_search_visibility', 'search', S::Medium, E::High, ['found' => $top10, 'checked' => $checked], ['search.organic_top10', 'search.keywords_checked']);
            }
            $shown = (int) $this->value('search.local_pack_shown');
            if ($shown > 0 && (int) $this->value('search.local_pack_present') < $shown / 2) {
                $add('missing_from_local_pack', 'search', S::Medium, E::Medium, ['shown' => $shown, 'present' => (int) $this->value('search.local_pack_present')], ['search.local_pack_shown', 'search.local_pack_present']);
            }
        }

        // Reputation
        if ($this->available('reputation.review_count')) {
            $count = (int) $this->value('reputation.review_count');
            $rating = $this->available('reputation.rating') ? (float) $this->value('reputation.rating') : null;
            if ($rating !== null && $count >= 5 && $rating < 4.0) {
                $add('low_rating', 'reputation', S::High, E::High, ['rating' => $rating], ['reputation.rating', 'reputation.review_count']);
            }
            if ($count < 10) {
                $add('few_reviews', 'reputation', S::Medium, E::Medium, ['count' => $count], ['reputation.review_count']);
            }
        }

        // Consistency
        foreach (['phone', 'website', 'name'] as $field) {
            if ($this->available('consistency.'.$field) && $this->value('consistency.'.$field) === false) {
                $add('inconsistent_'.$field, 'consistency', S::Medium, E::Low, metrics: ['consistency.'.$field]);
            }
        }

        return $this->store($scan, $found);
    }

    /** @param array<string, array<string, mixed>> $found */
    private function store(Scan $scan, array $found): int
    {
        ScanFinding::query()->where('scan_id', $scan->getKey())->whereNotIn('rule', array_keys($found) ?: [''])->delete();

        foreach ($found as $rule => $f) {
            $finding = ScanFinding::query()->firstOrNew(['scan_id' => $scan->getKey(), 'rule' => $rule]);
            $finding->organization_id = $scan->organization_id;
            $finding->fill([
                'business_id' => $scan->business_id,
                'category' => $f['category'],
                'severity' => $f['severity'],
                'effort' => $f['effort'],
                'status' => $finding->status ?? FindingStatus::Open,
                'params' => $f['params'] ?: null,
                'evidence' => collect($f['metrics'])->map(fn ($m) => $this->facts->get($m))->filter()->map(fn (ScanResult $r) => [
                    'metric' => $r->metric,
                    'value' => is_scalar($r->value) || $r->value === null ? $r->value : null,
                    'availability' => $r->availability->value,
                    'provenance' => $r->provenance->value,
                    'provider' => $r->provider,
                    'source_url' => $r->source_url,
                    'collected_at' => $r->collected_at?->toIso8601String(),
                    'result_id' => $r->getKey(),
                ])->values()->all(),
            ])->save();
        }

        return count($found);
    }

    private function available(string $metric): bool
    {
        return $this->facts->get($metric)?->availability === A::Available;
    }

    private function value(string $metric): mixed
    {
        return $this->facts->get($metric)?->value;
    }
}
