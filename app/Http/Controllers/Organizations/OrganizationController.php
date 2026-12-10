<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationRequest;
use App\Http\Requests\Organizations\UpdateOrganizationRequest;
use App\Models\Organization;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Tenancy\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function create(): View
    {
        return view('organizations.create');
    }

    public function store(StoreOrganizationRequest $request, OrganizationService $organizations): RedirectResponse
    {
        $organization = $organizations->create($request->user(), $request->validated('name'));
        $request->user()->switchOrganization($organization);

        return redirect()->route('dashboard')->with('status', __('organizations.created'));
    }

    public function switch(Request $request, Organization $organization): RedirectResponse
    {
        abort_unless($request->user()->switchOrganization($organization), 403);

        return redirect()->route('dashboard');
    }

    public function edit(Request $request, Organization $organization, EntitlementService $entitlements): View
    {
        $this->authorize('update', $organization);

        return view('organizations.edit', [
            'organization' => $organization,
            'plan' => $entitlements->planFor($organization),
        ]);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization, AuditLogger $audit): RedirectResponse
    {
        $organization->update($request->validated());
        $audit->log('organization.updated', $organization, ['fields' => array_keys($organization->getChanges())]);

        return back()->with('status', __('common.saved'));
    }

    public function destroy(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        $this->authorize('delete', $organization);

        $request->validate([
            'confirm_name' => ['required', 'string', 'in:'.$organization->name],
        ]);

        $organizations->delete($organization, $request->user());

        return redirect()->route('dashboard')->with('status', __('organizations.deleted'));
    }
}
