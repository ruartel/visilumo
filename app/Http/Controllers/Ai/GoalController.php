<?php

namespace App\Http\Controllers\Ai;

use App\Enums\BusinessGoalType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateGoalsRequest;
use App\Models\Business;
use App\Modules\Businesses\BusinessGoalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class GoalController extends Controller
{
    public function edit(Business $business): View
    {
        $this->authorize('view', $business);

        return view('ai.goals', [
            'business' => $business,
            'goals' => $business->goals()->orderBy('priority')->get(),
            'preference' => $business->preference()->first(),
            'goalTypes' => BusinessGoalType::cases(),
        ]);
    }

    public function update(UpdateGoalsRequest $request, Business $business, BusinessGoalService $service): RedirectResponse
    {
        $service->save($business, $request->user(), $request->validated());

        return back()->with('status', __('ai.goals.saved'));
    }
}
