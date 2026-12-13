<?php

namespace App\Enums;

/**
 * Steps of a scan, one queued job each. The order of cases is the execution order; steps listed in
 * PARALLEL run together in a job batch. Only FINALIZE is required: every other step is optional and
 * its failure leaves the scan partially completed instead of failed.
 */
enum ScanStepKey: string
{
    case DiscoverBusiness = 'discover_business';
    case FetchBusinessDetails = 'fetch_business_details';
    case CollectSearchResults = 'collect_search_results';
    case AuditWebsite = 'audit_website';
    case FetchPageSpeed = 'fetch_pagespeed';
    case DiscoverCompetitors = 'discover_competitors';
    case CollectCompetitorMetrics = 'collect_competitor_metrics';
    case NormalizeResults = 'normalize_results';
    case CalculateScore = 'calculate_score';
    case Finalize = 'finalize';

    public const PARALLEL = [self::CollectSearchResults, self::AuditWebsite, self::FetchPageSpeed];

    public function label(): string
    {
        return __('scans.steps.'.$this->value);
    }

    /** Collection steps produce evidence; their failures decide between partial and failed. */
    public function collectsData(): bool
    {
        return ! in_array($this, [self::NormalizeResults, self::CalculateScore, self::Finalize], true);
    }

    public function isParallel(): bool
    {
        return in_array($this, self::PARALLEL, true);
    }

    /** @return list<self> Steps for a scan type, in execution order (from config scans.profiles). */
    public static function forType(ScanType $type): array
    {
        $configured = (array) config('visilumo.scans.profiles.'.$type->value.'.steps', []);
        $steps = array_values(array_filter(self::cases(), fn (self $s) => in_array($s->value, $configured, true)));

        if ($steps !== [] && ! in_array(self::Finalize, $steps, true)) {
            $steps[] = self::Finalize;
        }

        return $steps;
    }
}
