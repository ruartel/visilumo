<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\AiCompetitorAnalysisService;

class GenerateCompetitorAnalysisJob extends IntelligenceReportJob
{
    public function component(): string
    {
        return 'competitors';
    }

    public function componentClass(): ?string
    {
        return AiCompetitorAnalysisService::class;
    }
}
