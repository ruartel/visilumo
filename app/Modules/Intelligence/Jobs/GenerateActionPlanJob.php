<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\ActionPlanComponent;

class GenerateActionPlanJob extends IntelligenceReportJob
{
    public function component(): string
    {
        return 'action_plan';
    }

    public function componentClass(): ?string
    {
        return ActionPlanComponent::class;
    }
}
