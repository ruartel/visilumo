<?php

namespace App\Http\Controllers\Businesses;

use App\Enums\AppLocale;
use App\Enums\BusinessStatus;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Businesses\BusinessRequest;
use App\Models\Business;
use App\Modules\Billing\EntitlementService;
use App\Modules\Businesses\BusinessService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function __construct(private readonly BusinessService $businesses) {}

    public function index(TenantContext $tenant, EntitlementService $entitlements): View
    {
        $this->authorize('viewAny', Business::class);

        return view('businesses.index', [
            'businesses' => Business::query()->with('primaryLocation')->withCount(['keywords', 'competitors'])->orderBy('name')->paginate(20),
            'limit' => $entitlements->limit($tenant->get(), Feature::MaxBusinesses),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Business::class);

        return view('businesses.create', $this->formOptions());
    }

    public function store(BusinessRequest $request, TenantContext $tenant): RedirectResponse
    {
        $business = $this->businesses->create($tenant->get(), $request->user(), $request->toData());

        return redirect()->route('businesses.show', $business)->with('status', __('businesses.created'));
    }

    public function show(Business $business): View
    {
        $this->authorize('view', $business);

        $business->load(['locations', 'activeCompetitors']);

        return view('businesses.show', [
            'business' => $business,
            'latestScan' => $business->scans()->latest('id')->first(),
            'previousScore' => $business->scores()->latest('id')->skip(1)->value('score'),
        ]);
    }

    public function edit(Business $business): View
    {
        $this->authorize('update', $business);

        return view('businesses.edit', ['business' => $business->load('primaryLocation')] + $this->formOptions());
    }

    public function update(BusinessRequest $request, Business $business): RedirectResponse
    {
        $this->businesses->update($business, $request->toData());

        return redirect()->route('businesses.show', $business)->with('status', __('common.saved'));
    }

    public function destroy(Business $business): RedirectResponse
    {
        $this->authorize('delete', $business);

        $this->businesses->delete($business);

        return redirect()->route('businesses.index')->with('status', __('businesses.deleted'));
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return ['locales' => AppLocale::cases(), 'statuses' => BusinessStatus::editable()];
    }
}
