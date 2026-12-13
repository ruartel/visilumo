<?php

namespace App\Modules\Scans;

use App\Enums\ScanStepKey;
use App\Modules\Scans\Steps\BusinessProfileStep;
use App\Modules\Scans\Steps\CompetitorDiscoveryStep;
use App\Modules\Scans\Steps\ScanStepHandler;
use App\Modules\Scans\Steps\ScoringStep;
use App\Modules\Scans\Steps\SearchVisibilityStep;
use App\Modules\Scans\Steps\WebsiteAuditStep;
use Illuminate\Contracts\Container\Container;

class ScanStepRegistry
{
    /** @var array<string, class-string<ScanStepHandler>> */
    private const HANDLERS = [
        'business_profile' => BusinessProfileStep::class,
        'search_visibility' => SearchVisibilityStep::class,
        'website_audit' => WebsiteAuditStep::class,
        'competitor_discovery' => CompetitorDiscoveryStep::class,
        'scoring' => ScoringStep::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function handler(ScanStepKey $key): ScanStepHandler
    {
        return $this->container->make(self::HANDLERS[$key->value]);
    }
}
