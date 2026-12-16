<?php

namespace App\Http\Controllers\Ai;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateTaskRequest;
use App\Models\Business;
use App\Models\Organization;
use App\Models\Task;
use App\Modules\ActionPlans\ActionPlanService;
use App\Modules\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActionPlanController extends Controller
{
    use HandlesAiErrors;

    public function index(Business $business, ActionPlanService $plans, EntitlementService $entitlements): View
    {
        $this->authorize('view', $business);
        $plan = $plans->activePlan($business);

        return view('ai.plan', [
            'business' => $business,
            'plan' => $plan,
            'tasks' => $business->tasks()->whereNotNull('action_plan_id')->orderBy('due_date')->orderBy('id')->get()->groupBy(fn (Task $t) => $t->phase->value),
            'horizon' => (int) $entitlements->limit(Organization::query()->findOrFail($business->organization_id), Feature::ActionPlanHorizonDays),
        ]);
    }

    public function store(Request $request, Business $business, ActionPlanService $plans): RedirectResponse
    {
        $this->authorize('update', $business);

        return $this->attempt(fn () => $plans->generate($business, $request->user()), fn () => back()->with('status', __('ai.plan.generated')));
    }

    public function updateTask(UpdateTaskRequest $request, Business $business, Task $task, ActionPlanService $plans): RedirectResponse
    {
        abort_unless($task->business_id === $business->getKey(), 404);
        $plans->updateTask($task, $request->user(), $request->validated());

        return back()->with('status', __('ai.plan.task_updated'));
    }
}
