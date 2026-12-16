<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\OpportunityDiscoveryService;

class DiscoverBusinessOpportunitiesJob extends IntelligenceReportJob
{
    public function component(): string
    {
        return 'opportunities';
    }

    public function componentClass(): ?string
    {
        return OpportunityDiscoveryService::class;
    }
}
