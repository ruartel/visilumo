<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __invoke(): View
    {
        return view('pricing', [
            'plans' => Plan::query()->with('featureLimits')->where('is_active', true)->where('is_public', true)->orderBy('sort_order')->get(),
        ]);
    }
}
