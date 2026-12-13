<?php

namespace App\Livewire;

use App\Enums\CompetitorStatus;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Scans\ScanComparator;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Live scan progress (polls while active) and, once finished, the scan results. */
class ScanProgress extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $scanId;

    #[Locked]
    public int $businessId;

    public function mount(Scan $scan): void
    {
        $this->authorize('view', $scan->business);
        $this->scanId = $scan->getKey();
        $this->businessId = $scan->business_id;
    }

    public function render(ScanComparator $comparator): View
    {
        $business = Business::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('organization_id', auth()->user()->organizations()->select('organizations.id'))
            ->findOrFail($this->businessId);
        $this->authorize('view', $business);

        $scan = Scan::withoutGlobalScopes()
            ->where('organization_id', $business->organization_id)
            ->where('business_id', $business->getKey())
            ->with(['steps' => fn ($q) => $q->withoutGlobalScopes(), 'keywordResults' => fn ($q) => $q->withoutGlobalScopes(), 'websiteAudit' => fn ($q) => $q->withoutGlobalScopes()])
            ->findOrFail($this->scanId);

        $finished = $scan->status->hasResults();

        return view('livewire.scan-progress', [
            'business' => $business,
            'scan' => $scan,
            'comparison' => $finished ? $comparator->compare($scan) : null,
            'listing' => $scan->steps->firstWhere(fn ($s) => $s->step->value === 'business_profile'),
            'suggestions' => $finished
                ? $scan->discoveredCompetitors()->withoutGlobalScopes()->where('status', CompetitorStatus::Suggested->value)->orderByDesc('discovery_score')->get()
                : collect(),
            'canEdit' => auth()->user()->can('update', $business),
        ]);
    }
}
