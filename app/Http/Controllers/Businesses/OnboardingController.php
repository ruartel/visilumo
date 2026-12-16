<?php

namespace App\Http\Controllers\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\View\View;

/** Hosts the Livewire onboarding wizard (new business or resuming an unfinished one). */
class OnboardingController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', Business::class);

        return view('businesses.onboarding', ['business' => null]);
    }

    public function edit(Business $business): View
    {
        $this->authorize('update', $business);

        return view('businesses.onboarding', ['business' => $business]);
    }
}
