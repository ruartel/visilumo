<?php

namespace App\Http\Controllers\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Hosts the Livewire onboarding wizard (new business or resuming an unfinished one). */
class OnboardingController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', Business::class);

        return view('businesses.onboarding', ['business' => null, 'step' => null]);
    }

    /** ?step=N opens a reachable step directly, e.g. 2 to link a listing after setup is finished. */
    public function edit(Request $request, Business $business): View
    {
        $this->authorize('update', $business);

        return view('businesses.onboarding', [
            'business' => $business,
            'step' => $request->integer('step') ?: null,
        ]);
    }
}
