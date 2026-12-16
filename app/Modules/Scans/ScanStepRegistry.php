<?php

namespace App\Modules\Scans;

use App\Enums\ScanStepKey;
use App\Modules\Scans\Steps\AuditWebsiteStep;
use App\Modules\Scans\Steps\CalculateScoreStep;
use App\Modules\Scans\Steps\CollectCompetitorMetricsStep;
use App\Modules\Scans\Steps\CollectSearchResultsStep;
use App\Modules\Scans\Steps\DiscoverBusinessStep;
use App\Modules\Scans\Steps\DiscoverCompetitorsStep;
use App\Modules\Scans\Steps\FetchBusinessDetailsStep;
use App\Modules\Scans\Steps\FetchPageSpeedStep;
use App\Modules\Scans\Steps\FinalizeStep;
use App\Modules\Scans\Steps\NormalizeResultsStep;
use App\Modules\Scans\Steps\ScanStepHandler;
use Illuminate\Contracts\Container\Container;

class ScanStepRegistry
{
    /** @var array<string, class-string<ScanStepHandler>> */
    private const HANDLERS = [
        'discover_business' => DiscoverBusinessStep::class,
        'fetch_business_details' => FetchBusinessDetailsStep::class,
        'collect_search_results' => CollectSearchResultsStep::class,
        'audit_website' => AuditWebsiteStep::class,
        'fetch_pagespeed' => FetchPageSpeedStep::class,
        'discover_competitors' => DiscoverCompetitorsStep::class,
        'collect_competitor_metrics' => CollectCompetitorMetricsStep::class,
        'normalize_results' => NormalizeResultsStep::class,
        'calculate_score' => CalculateScoreStep::class,
        'finalize' => FinalizeStep::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function handler(ScanStepKey $key): ScanStepHandler
    {
        return $this->container->make(self::HANDLERS[$key->value]);
    }
}
