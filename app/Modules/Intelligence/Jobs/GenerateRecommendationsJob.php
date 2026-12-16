<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\RecommendationComponent;

class GenerateRecommendationsJob extends IntelligenceReportJob
{
    public function component(): string
    {
        return 'recommendations';
    }

    public function componentClass(): ?string
    {
        return RecommendationComponent::class;
    }
}
