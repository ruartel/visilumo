<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\ReputationIntelligenceService;

class AnalyzeReputationJob extends IntelligenceReportJob
{
    public function component(): string
    {
        return 'reputation';
    }

    public function componentClass(): ?string
    {
        return ReputationIntelligenceService::class;
    }
}
