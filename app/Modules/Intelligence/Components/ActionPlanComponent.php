<?php

namespace App\Modules\Intelligence\Components;

use App\Models\IntelligenceReport;
use App\Modules\ActionPlans\ActionPlanService;
use App\Modules\Intelligence\Data\BusinessContext;

/** Builds the action plan from the business's active recommendations (deterministic, no AI call). */
class ActionPlanComponent implements IntelligenceComponent
{
    use ComponentHelpers;

    public function __construct(private readonly ActionPlanService $plans) {}

    public function run(IntelligenceReport $report, BusinessContext $context): array
    {
        $plan = $this->plans->generate($this->business($report), $this->requester($report), $report);

        return ['plan_id' => $plan->getKey(), 'tasks' => $plan->tasks()->count()];
    }
}
