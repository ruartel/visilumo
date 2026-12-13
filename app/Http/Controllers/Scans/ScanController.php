<?php

namespace App\Http\Controllers\Scans;

use App\Enums\ScanTrigger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scans\StartScanRequest;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Scans\Exceptions\ScanAlreadyRunning;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Modules\Scans\ScanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ScanController extends Controller
{
    public function index(Business $business): View
    {
        $this->authorize('view', $business);

        return view('scans.index', [
            'business' => $business,
            'scans' => $business->scans()->with('businessScore')->latest('id')->paginate(20),
            'history' => $business->scores()->whereNotNull('overall')->oldest('computed_at')->limit(50)
                ->get(['id', 'scan_id', 'overall', 'coverage', 'is_partial', 'simulated', 'version', 'computed_at']),
        ]);
    }

    public function store(StartScanRequest $request, Business $business, ScanService $scans): RedirectResponse
    {
        try {
            $scan = $scans->start($business, $request->user(), $request->scanType(), ScanTrigger::Manual);
        } catch (ScanAlreadyRunning $e) {
            return $e->scan
                ? redirect()->route('businesses.scans.show', [$business, $e->scan])->with('status', $e->getMessage())
                : back()->with('error', $e->getMessage());
        } catch (FeatureLimitExceeded|ScanBudgetUnavailable $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $scan->wasRecentlyCreated ? __('scans.started') : __('scans.deduplicated');

        return redirect()->route('businesses.scans.show', [$business, $scan])->with('status', $message);
    }

    public function show(Business $business, Scan $scan): View
    {
        $this->authorize('view', $business);
        abort_unless($scan->business_id === $business->getKey(), 404);

        return view('scans.show', ['business' => $business, 'scan' => $scan]);
    }
}
