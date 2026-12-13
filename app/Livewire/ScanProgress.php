<?php

namespace App\Livewire;

use App\Enums\CompetitorStatus;
use App\Enums\FindingStatus;
use App\Models\Business;
use App\Models\BusinessScore;
use App\Models\Competitor;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Modules\Scans\ScanComparator;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Live scan progress (polls while active) and, once finished, the scan summary.
 *
 * Livewire update requests do not pass through the `tenant` middleware, so every query here
 * drops the global scope and adds an explicit organization_id constraint instead (CLAUDE.md rule 1),
 * and authorization is re-checked on every render.
 */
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
        $org = $business->organization_id;

        $scan = Scan::withoutGlobalScopes()
            ->where('organization_id', $org)
            ->where('business_id', $business->getKey())
            ->with(['steps' => fn ($q) => $q->withoutGlobalScopes()->where('organization_id', $org)->orderBy('id')])
            ->findOrFail($this->scanId);

        $finished = $scan->status->hasResults();
        $score = $finished ? BusinessScore::withoutGlobalScopes()->where('organization_id', $org)
            ->with(['breakdowns' => fn ($q) => $q->withoutGlobalScopes()->where('organization_id', $org)])
            ->where('scan_id', $scan->getKey())->first() : null;

        $comparison = $finished ? $comparator->compare($scan) : null;

        return view('livewire.scan-progress', [
            'business' => $business,
            'scan' => $scan,
            'score' => $score,
            'scoreComparison' => $comparison['score'] ?? null,
            'keywordChanges' => $comparison['keywords'] ?? [],
            'findings' => $finished
                ? ScanFinding::withoutGlobalScopes()->where('organization_id', $org)->where('scan_id', $scan->getKey())
                    ->where('status', FindingStatus::Open->value)->get()->sortBy(fn ($f) => $f->severity->rank())->take(5)
                : collect(),
            'suggestions' => $finished
                ? Competitor::withoutGlobalScopes()->where('organization_id', $org)->where('business_id', $business->getKey())
                    ->where('discovered_in_scan_id', $scan->getKey())->where('status', CompetitorStatus::Suggested->value)
                    ->orderByDesc('relevance_score')->limit(10)->get()
                : collect(),
        ]);
    }
}
