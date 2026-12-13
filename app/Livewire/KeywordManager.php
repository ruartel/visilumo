<?php

namespace App\Livewire;

use App\Enums\KeywordIntent;
use App\Models\Business;
use App\Models\BusinessKeyword;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Businesses\BusinessService;
use App\Modules\Businesses\Data\KeywordData;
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

    #[Validate('required|string|in:branded,local,commercial,informational,service')]
    public string $intent = 'local';

    #[Validate('required|string|in:mobile,desktop')]
    public string $device = 'mobile';

    #[Validate('required|integer|in:1,2,3')]
    public int $priority = 2;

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
            $service->addKeyword($business, new KeywordData(
                keyword: $this->keyword,
                intent: KeywordIntent::from($this->intent),
                device: $this->device,
                priority: $this->priority,
            ));
            $this->reset('keyword');
        } catch (FeatureLimitExceeded $e) {
            $this->limitError = $e->getMessage();
        }
    }

    public function remove(int $keywordId, BusinessService $service): void
    {
        $business = $this->business();
        $this->authorize('update', $business);

        $keyword = BusinessKeyword::withoutGlobalScopes()
            ->where('organization_id', $business->organization_id)
            ->where('business_id', $business->getKey())
            ->findOrFail($keywordId);

        $service->removeKeyword($keyword);
    }

    public function toggle(int $keywordId, BusinessService $service): void
    {
        $business = $this->business();
        $this->authorize('update', $business);

        $keyword = BusinessKeyword::withoutGlobalScopes()
            ->where('organization_id', $business->organization_id)
            ->where('business_id', $business->getKey())
            ->findOrFail($keywordId);

        $service->setKeywordActive($keyword, ! $keyword->is_active);
    }

    public function render(): View
    {
        $business = $this->business();

        return view('livewire.keyword-manager', [
            'keywords' => BusinessKeyword::withoutGlobalScopes()
                ->where('organization_id', $business->organization_id)
                ->where('business_id', $business->getKey())
                ->orderBy('priority')->orderBy('keyword')->get(),
            'intents' => KeywordIntent::options(),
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
