<?php

namespace App\Livewire;

use App\Enums\AppLocale;
use App\Enums\Feature;
use App\Models\Business;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Discovery\BusinessDiscoveryService;
use App\Modules\Discovery\Data\OnboardingBusinessData;
use App\Modules\Discovery\Exceptions\DiscoveryUnavailable;
use App\Modules\Discovery\IdentityMatcher;
use App\Modules\Discovery\KeywordSuggester;
use App\Modules\Discovery\OnboardingService;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Scans\Exceptions\ScanAlreadyRunning;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Rules\SafeExternalUrl;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Five-step onboarding wizard. Thin: validation + authorization here, every state change in
 * OnboardingService. Every action re-authorizes against the locked business id.
 */
class BusinessOnboarding extends Component
{
    use AuthorizesRequests;

    public const SOCIAL_PLATFORMS = ['facebook', 'instagram', 'tiktok', 'linkedin', 'youtube'];

    #[Locked]
    public ?int $businessId = null;

    #[Locked]
    public int $maxStep = 1;

    public int $step = 1;

    // Step 1 — business information.
    public string $name = '';

    public string $alternative_names = '';

    public string $category = '';

    public string $country_code = 'IL';

    public string $city = '';

    public string $address_line = '';

    public bool $has_physical_location = true;

    public bool $has_website = true;

    public string $website_url = '';

    public string $phone = '';

    public string $locale = 'he';

    public string $service_areas = '';

    public string $services = '';

    /** @var array<string, string> */
    public array $social_links = [];

    // Step 2 — discovery.
    public bool $discovered = false;

    public ?string $discoveryError = null;

    public string $listingQuery = '';

    public bool $manualSearch = false;

    // Step 3 — confirmation: field => 'user'|'provider', and the user's (editable) values.
    /** @var array<string, string> */
    public array $choices = [];

    /** @var array<string, string|null> */
    public array $confirm = [];

    // Step 4 — keywords.
    /** @var list<string> */
    public array $keywords = [];

    public string $newKeyword = '';

    public ?string $errorMessage = null;

    public function mount(?Business $business = null, ?int $startStep = null): void
    {
        $this->social_links = array_fill_keys(self::SOCIAL_PLATFORMS, '');
        $this->locale = app()->getLocale();

        if (! $business) {
            $this->authorize('create', Business::class);

            return;
        }

        $this->authorize('update', $business);
        $this->businessId = $business->getKey();
        $this->fillFromBusiness($business);
        $this->maxStep = $business->onboarding_step ?? 5;
        $this->step = $startStep === null ? $this->maxStep : max(1, min($this->maxStep, $startStep));
        $this->prepareStep($business);
    }

    public function saveInformation(OnboardingService $onboarding, TenantContext $tenant): void
    {
        $business = $this->businessId ? $this->business() : null;
        $business ? $this->authorize('update', $business) : $this->authorize('create', Business::class);

        $this->website_url = $this->normalizeUrl($this->website_url);
        foreach ($this->social_links as $platform => $url) {
            $this->social_links[$platform] = $this->normalizeUrl($url);
        }

        $validated = $this->validate($this->informationRules());
        $this->errorMessage = null;

        try {
            $business = $onboarding->saveBusinessInformation(
                $tenant->get() ?? abort(403),
                auth()->user(),
                $business,
                OnboardingBusinessData::fromArray($validated),
            );
        } catch (FeatureLimitExceeded $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->businessId = $business->getKey();
        $this->goToStep(2, $business);
    }

    /** Automatic search from the business details. */
    public function discover(BusinessDiscoveryService $discovery): void
    {
        $this->findListings(fn (Business $business) => $discovery->discover($business), manual: false);
    }

    /** Search by free text or a pasted Google Maps link. */
    public function searchListing(BusinessDiscoveryService $discovery): void
    {
        $this->authorize('update', $this->business());
        $this->validate(['listingQuery' => ['required', 'string', 'min:2', 'max:2048']]);
        $this->findListings(fn (Business $business) => $discovery->search($business, $this->listingQuery), manual: true);
    }

    /** @param callable(Business): mixed $find */
    private function findListings(callable $find, bool $manual): void
    {
        $business = $this->business();
        $this->authorize('update', $business);
        $this->discoveryError = null;
        $this->manualSearch = $manual;

        try {
            $find($business);
        } catch (DiscoveryUnavailable $e) {
            $this->discoveryError = $e->getMessage();
        } catch (ProviderNotConfigured|ProviderRequestFailed|TransientProviderError $e) {
            // The exact cause is for the super admin (log, API usage screen); the customer can continue without a listing.
            Log::warning('Listing search failed', ['business_id' => $business->getKey(), 'error' => $e->getMessage()]);
            $this->discoveryError = DiscoveryUnavailable::blocked()->getMessage();
        }

        $this->discovered = true;
    }

    public function selectCandidate(int $candidateId, OnboardingService $onboarding, BusinessDiscoveryService $discovery): void
    {
        $business = $this->business();
        $this->authorize('update', $business);

        $candidate = $discovery->candidates($business)->findOrFail($candidateId);
        $onboarding->selectCandidate($business, $candidate);

        $this->goToStep(3, $business->refresh());
    }

    public function continueWithoutListing(OnboardingService $onboarding): void
    {
        $business = $this->business();
        $this->authorize('update', $business);

        $onboarding->continueWithoutListing($business);
        $this->goToStep(3, $business->refresh());
    }

    public function confirmInformation(OnboardingService $onboarding): void
    {
        $business = $this->business();
        $this->authorize('update', $business);

        $this->confirm['website_url'] = $this->normalizeUrl((string) ($this->confirm['website_url'] ?? ''));
        $this->validate([
            'confirm.name' => ['required', 'string', 'max:160'],
            'confirm.phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
            'confirm.website_url' => ['nullable', 'string', 'max:2048', new SafeExternalUrl],
            'confirm.address_line' => ['nullable', 'string', 'max:255'],
            'confirm.category' => ['nullable', 'string', 'max:120'],
            'choices.*' => ['in:user,provider'],
        ]);

        $onboarding->confirmInformation($business, $this->choices, array_map(fn ($v) => $v === '' ? null : $v, $this->confirm));
        $this->goToStep(4, $business->refresh());
    }

    public function addKeyword(): void
    {
        $this->authorize('update', $this->business());
        $this->validate(['newKeyword' => ['required', 'string', 'min:2', 'max:120']]);

        $keyword = Normalizer::keyword($this->newKeyword);
        if (! in_array($keyword, $this->keywords, true)) {
            $this->keywords[] = $keyword;
        }
        $this->reset('newKeyword');
    }

    public function removeKeyword(int $index): void
    {
        $this->authorize('update', $this->business());
        unset($this->keywords[$index]);
        $this->keywords = array_values($this->keywords);
    }

    public function saveKeywords(OnboardingService $onboarding): void
    {
        $business = $this->business();
        $this->authorize('update', $business);
        $this->validate(['keywords' => ['array', 'max:200'], 'keywords.*' => ['string', 'min:2', 'max:120']]);
        $this->errorMessage = null;

        try {
            $onboarding->saveKeywords($business, $this->keywords);
        } catch (FeatureLimitExceeded $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->goToStep(5, $business->refresh());
    }

    public function startScan(OnboardingService $onboarding)
    {
        $business = $this->business();
        $this->authorize('runScan', $business);
        $this->errorMessage = null;

        try {
            $scan = $onboarding->startInitialScan($business, auth()->user());
        } catch (ScanAlreadyRunning $e) {
            if ($e->scan) {
                return $this->redirectRoute('businesses.scans.show', [$business, $e->scan]);
            }
            $this->errorMessage = $e->getMessage();

            return null;
        } catch (FeatureLimitExceeded|ScanBudgetUnavailable $e) {
            $this->errorMessage = $e->getMessage();

            return null;
        }

        return $this->redirectRoute('businesses.scans.show', [$business, $scan]);
    }

    public function goTo(int $step): void
    {
        if ($this->businessId) {
            $this->authorize('update', $this->business());
        }
        if ($step >= 1 && $step <= $this->maxStep) {
            $this->step = $step;
            $this->errorMessage = null;
            if ($this->businessId) {
                $this->prepareStep($this->business());
            }
        }
    }

    public function render(EntitlementService $entitlements, OnboardingService $onboarding, BusinessDiscoveryService $discovery): View
    {
        $business = $this->businessId ? $this->business() : null;
        $candidates = $business && $this->step === 2
            ? $discovery->candidates($business)->orderByDesc('confidence')->orderBy('id')->get()
            : collect();
        $selected = $business?->selectedCandidate();

        return view('livewire.business-onboarding', [
            'business' => $business,
            'candidates' => $candidates,
            'ambiguous' => IdentityMatcher::isAmbiguous($candidates->pluck('confidence')->all()),
            'selected' => $selected,
            'demoListings' => $discovery->isDemo() && $discovery->isAvailable(),
            'providerValues' => $selected ? $onboarding->providerValues($selected) : [],
            'keywordLimit' => $business ? $entitlements->limit($business->organization, Feature::MaxKeywordsPerBusiness) : null,
            'locales' => AppLocale::cases(),
            'canRunScan' => $business && auth()->user()->can('runScan', $business),
        ]);
    }

    /** @return array<string, mixed> */
    private function informationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'alternative_names' => ['nullable', 'string', 'max:500'],
            'category' => ['required', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'has_physical_location' => ['boolean'],
            'city' => [Rule::requiredIf($this->has_physical_location), 'nullable', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'service_areas' => [Rule::requiredIf(! $this->has_physical_location), 'nullable', 'string', 'max:1000'],
            'services' => ['nullable', 'string', 'max:1000'],
            'has_website' => ['boolean'],
            'website_url' => [Rule::requiredIf($this->has_website), 'nullable', 'string', 'max:2048', new SafeExternalUrl],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
            'locale' => ['required', Rule::enum(AppLocale::class)],
            'social_links' => ['array'],
            'social_links.*' => ['nullable', 'string', 'max:2048', new SafeExternalUrl],
        ];
    }

    private function goToStep(int $step, Business $business): void
    {
        $this->maxStep = max($this->maxStep, $step);
        $this->step = $step;
        $this->errorMessage = null;
        $this->prepareStep($business);
    }

    private function prepareStep(Business $business): void
    {
        if ($this->step === 2) {
            $this->discovered = app(BusinessDiscoveryService::class)->candidates($business)->exists();
        }

        if ($this->step === 3) {
            $location = $business->primaryLocation()->first();
            $this->confirm = [
                'name' => $business->name,
                'phone' => $business->phone,
                'website_url' => $business->website_url,
                'address_line' => $location?->address_line,
                'category' => $business->category,
            ];
            $this->choices = array_fill_keys(OnboardingService::CONFIRMABLE_FIELDS, 'user');
            foreach (OnboardingService::CONFIRMABLE_FIELDS as $field) {
                if ($business->fieldSource($field) === 'provider') {
                    $this->choices[$field] = 'provider';
                }
            }
        }

        if ($this->step === 4) {
            $existing = $business->keywords()->orderBy('id')->pluck('keyword')->all();
            $this->keywords = $existing ?: app(KeywordSuggester::class)->suggest(
                $business,
                $business->primaryLocation()->value('city'),
                (int) config('visilumo.discovery.max_keyword_suggestions', 15),
            );
        }
    }

    private function fillFromBusiness(Business $business): void
    {
        $location = $business->primaryLocation()->first();
        $this->name = $business->name;
        $this->alternative_names = implode(', ', $business->alternative_names ?? []);
        $this->category = (string) $business->category;
        $this->country_code = $business->country_code ?? 'IL';
        $this->city = (string) ($location->city ?? '');
        $this->address_line = (string) ($location->address_line ?? '');
        $this->has_physical_location = (bool) $business->has_physical_location;
        $this->has_website = $business->website_url !== null;
        $this->website_url = (string) $business->website_url;
        $this->phone = (string) $business->phone;
        $this->locale = $business->locale;
        $this->service_areas = implode(', ', $business->service_areas ?? []);
        $this->services = implode(', ', $business->services ?? []);
        foreach (self::SOCIAL_PLATFORMS as $platform) {
            $this->social_links[$platform] = (string) ($business->social_links[$platform] ?? '');
        }
    }

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $url)) {
            $url = 'https://'.$url;
        }

        return $url;
    }

    private function business(): Business
    {
        // Explicit organization check in addition to the tenant scope and policies.
        return Business::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('organization_id', auth()->user()->organizations()->select('organizations.id'))
            ->findOrFail($this->businessId);
    }
}
