<?php

namespace App\Modules\Scans;

use App\Enums\Feature;
use App\Enums\ScanType;
use App\Models\Business;
use App\Modules\Billing\EntitlementService;

/**
 * Resolves what one scan may collect: the scan-type profile (config visilumo.scans.profiles) narrowed by
 * the organization's plan limits. Stored on the scan so a running scan is not affected by plan changes.
 */
class ScanScopeResolver
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /** @return array<string, mixed> */
    public function resolve(Business $business, ScanType $type): array
    {
        $organization = $business->organization;
        $profile = (array) config('visilumo.scans.profiles.'.$type->value, []);
        $limit = fn (Feature $f) => $this->entitlements->limit($organization, $f);
        $min = fn (?int ...$values) => ($filtered = array_filter($values, fn ($v) => $v !== null)) === [] ? null : min($filtered);

        $strategies = array_values(array_intersect(
            (array) config('visilumo.scans.pagespeed_strategies', ['mobile', 'desktop']),
            (array) ($profile['strategies'] ?? ['mobile', 'desktop']),
        ));

        return [
            'type' => $type->value,
            'max_keywords' => $min($limit(Feature::MaxKeywordsPerBusiness), $profile['max_keywords'] ?? null),
            'max_results' => $min((int) config('visilumo.scans.search_depth', 20), $limit(Feature::MaxResultsPerQuery)) ?? 20,
            'max_pages' => $min((int) config('visilumo.website_audit.max_pages', 20), $limit(Feature::MaxPagesPerAudit), $profile['max_pages'] ?? null) ?? 1,
            'max_depth' => (int) config('visilumo.website_audit.max_depth', 3),
            'strategies' => $strategies,
            'competitors' => $this->entitlements->enabled($organization, Feature::CompetitorMonitoring),
            'max_competitors' => $limit(Feature::MaxCompetitorsPerBusiness),
            'competitor_pagespeed' => (bool) config('visilumo.scans.competitor_pagespeed', true),
        ];
    }
}
