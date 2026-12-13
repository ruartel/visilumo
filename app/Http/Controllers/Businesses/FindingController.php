<?php

namespace App\Http\Controllers\Businesses;

use App\Enums\FindingStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ScanFinding;
use App\Modules\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FindingController extends Controller
{
    public function update(Request $request, Business $business, ScanFinding $finding, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($finding->business_id === $business->getKey(), 404);

        $status = FindingStatus::from($request->validate([
            'status' => ['required', Rule::enum(FindingStatus::class)],
        ])['status']);

        $finding->forceFill(['status' => $status])->save();
        $audit->log('business.finding_status', $business, ['rule' => $finding->rule, 'status' => $status->value]);

        return back()->with('status', __('findings.updated'));
    }
}
