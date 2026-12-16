<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\BusinessIntelligenceService;

class GenerateBusinessIntelligenceJob extends IntelligenceReportJob
{
    public function component(): string
    {
        return 'intelligence';
    }

    public function componentClass(): ?string
    {
        return BusinessIntelligenceService::class;
    }
}
