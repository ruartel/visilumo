<?php

namespace App\Livewire;

use App\Models\Business;
use App\Models\BusinessKeyword;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Businesses\BusinessService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Thin UI component: validation + authorization here, business rules in BusinessService.
 * Livewire requests do not pass through the `tenant` middleware, so every action
 * re-authorizes against the (locked) business id.
 */
class KeywordManager extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $businessId;

    #[Validate('required|string|min:2|max:120')]
    public string $keyword = '';

    public ?string $limitError = null;

    public function mount(Business $business): void
    {
        $this->authorize('view', $business);
        $this->businessId = $business->getKey();
    }

    public function add(BusinessService $service): void
    {
        $business = $this->business();
        $this->authorize('update', $business);
        $this->validate();
        $this->limitError = null;

        try {
            $service->addKeyword($business, $this->keyword);
            $this->reset('keyword');
        } catch (FeatureLimitExceeded $e) {
            $this->limitError = $e->getMessage();
        }
    }

    public function remove(int $keywordId, BusinessService $service): void
    {
        $business = $this->business();
        $this->authorize('update', $business);

        $keyword = BusinessKeyword::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($keywordId);

        $service->removeKeyword($keyword);
    }

    public function render(): View
    {
        $business = $this->business();

        return view('livewire.keyword-manager', [
            'keywords' => $business->keywords()->orderBy('keyword')->get(),
            'canEdit' => auth()->user()->can('update', $business),
        ]);
    }

    private function business(): Business
    {
        // Explicit organization check (no tenant scope on Livewire update requests).
        return Business::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('organization_id', auth()->user()->organizations()->select('organizations.id'))
            ->findOrFail($this->businessId);
    }
}
