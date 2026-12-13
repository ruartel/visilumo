<?php

namespace App\Modules\Discovery;

use App\Enums\BusinessStatus;
use App\Enums\Feature;
use App\Enums\OwnershipStatus;
use App\Enums\ScanTrigger;
use App\Enums\ScanType;
use App\Models\Business;
use App\Models\BusinessDiscoveryCandidate;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Businesses\BusinessService;
use App\Modules\Businesses\Data\BusinessData;
use App\Modules\Businesses\Data\LocationData;
use App\Modules\Discovery\Data\OnboardingBusinessData;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Scans\ScanService;
use App\Modules\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\DB;

/**
 * Business rules of the 5-step onboarding wizard. The wizard UI only collects input and
 * authorizes; every state change happens here.
 */
class OnboardingService
{
    /** Fields a provider listing may propose in step 3. */
    public const CONFIRMABLE_FIELDS = ['name', 'phone', 'website_url', 'address_line', 'category'];

    public function __construct(
        private readonly BusinessService $businesses,
        private readonly EntitlementService $entitlements,
        private readonly ScanService $scans,
        private readonly AuditLogger $audit,
        private readonly UrlSafetyValidator $urls,
    ) {}

    /**
     * Step 1. Creates the business (status "onboarding") or updates it when resuming.
     *
     * @throws FeatureLimitExceeded
     */
    public function saveBusinessInformation(Organization $organization, User $actor, ?Business $business, OnboardingBusinessData $data): Business
    {
        return DB::transaction(function () use ($organization, $actor, $business, $data) {
            $core = new BusinessData(
                name: $data->name,
                category: $data->category,
                description: $business?->description,
                websiteUrl: $data->websiteUrl,
                phone: $data->phone,
                email: $business?->email,
                locale: $data->locale,
                status: $business?->status ?? BusinessStatus::Onboarding,
                primaryLocation: $data->hasPhysicalLocation && $data->city
                    ? new LocationData(city: $data->city, addressLine: $data->addressLine, countryCode: $data->countryCode)
                    : null,
            );

            $business = $business
                ? $this->businesses->update($business, $core)
                : $this->businesses->create($organization, $actor, $core);

            if (! $data->hasPhysicalLocation) {
                $business->locations()->delete();
            }

            $business->forceFill([
                'alternative_names' => $data->alternativeNames ?: null,
                'services' => $data->services ?: null,
                'service_areas' => $data->serviceAreas ?: null,
                'social_links' => $data->socialLinks ?: null,
                'has_physical_location' => $data->hasPhysicalLocation,
                'country_code' => $data->countryCode,
                'field_sources' => array_fill_keys(self::CONFIRMABLE_FIELDS, 'user'),
                'onboarding_step' => $business->isOnboarding() ? max(2, (int) $business->onboarding_step) : null,
            ])->save();

            return $business;
        });
    }

    /** Step 2 → user picked a listing. This is NOT ownership verification. */
    public function selectCandidate(Business $business, BusinessDiscoveryCandidate $candidate): Business
    {
        abort_unless($candidate->business_id === $business->getKey(), 404);

        DB::transaction(function () use ($business, $candidate) {
            $business->discoveryCandidates()->update(['is_selected' => false]);
            $candidate->forceFill(['is_selected' => true])->save();

            $business->forceFill([
                'identity_provider' => $candidate->provider,
                'identity_provider_id' => $candidate->provider_id,
                'identity_match_score' => $candidate->confidence,
                'identity_confirmed_at' => null,
                'google_place_id' => $candidate->provider === 'google_places' ? $candidate->provider_id : $business->google_place_id,
                'ownership_status' => OwnershipStatus::Unverified,
                'onboarding_step' => $this->advance($business, 3),
            ])->save();
        });

        $this->audit->log('business.listing_selected', $business, [
            'provider' => $candidate->provider,
            'confidence' => $candidate->confidence,
        ]);

        return $business;
    }

    /** Step 2 → no listing matches; continue with the information the user entered. */
    public function continueWithoutListing(Business $business): Business
    {
        $business->discoveryCandidates()->update(['is_selected' => false]);
        $business->forceFill([
            'identity_provider' => null,
            'identity_provider_id' => null,
            'identity_match_score' => null,
            'identity_confirmed_at' => null,
            'onboarding_step' => $this->advance($business, 3),
        ])->save();

        return $business;
    }

    /**
     * Step 3. For each field the user chose to keep their own value or the listing's.
     * Edited values always count as user-provided.
     *
     * @param  array<string, 'user'|'provider'>  $choices
     * @param  array<string, string|null>  $userValues  the (possibly corrected) user values
     */
    public function confirmInformation(Business $business, array $choices, array $userValues): Business
    {
        $candidate = $business->discoveryCandidates()->where('is_selected', true)->first();
        $providerValues = $candidate ? $this->providerValues($candidate) : [];

        $sources = $business->field_sources ?? [];
        $final = [];
        foreach (self::CONFIRMABLE_FIELDS as $field) {
            $useProvider = ($choices[$field] ?? 'user') === 'provider' && filled($providerValues[$field] ?? null);
            $final[$field] = $useProvider ? $providerValues[$field] : ($userValues[$field] ?? null);
            $sources[$field] = $useProvider ? 'provider' : 'user';
        }

        DB::transaction(function () use ($business, $final, $sources, $candidate) {
            $business->forceFill([
                'name' => $final['name'] ?: $business->name,
                'phone' => $final['phone'],
                'website_url' => $final['website_url'],
                'category' => $final['category'],
                'field_sources' => $sources,
                'identity_confirmed_at' => $candidate ? now() : null,
                'onboarding_step' => $this->advance($business, 4),
            ])->save();

            if ($business->has_physical_location) {
                $business->primaryLocation()->first()?->update(['address_line' => $final['address_line']]);
            }
        });

        $this->audit->log('business.information_confirmed', $business, [
            'provider_fields' => array_keys(array_filter($sources, fn ($s) => $s === 'provider')),
        ]);

        return $business;
    }

    /**
     * Step 4. Replaces the business keywords with the given list, atomically within plan limits.
     *
     * @param  list<string>  $keywords
     *
     * @throws FeatureLimitExceeded
     */
    public function saveKeywords(Business $business, array $keywords): Business
    {
        $keywords = array_values(array_unique(array_filter(array_map(Normalizer::keyword(...), $keywords), fn ($k) => mb_strlen($k) >= 2)));

        $limit = $this->entitlements->limit($business->organization, Feature::MaxKeywordsPerBusiness);
        if ($limit !== null && count($keywords) > $limit) {
            throw new FeatureLimitExceeded(Feature::MaxKeywordsPerBusiness, $limit);
        }

        DB::transaction(function () use ($business, $keywords) {
            foreach ($business->keywords()->get() as $existing) {
                if (! in_array($existing->keyword, $keywords, true)) {
                    $this->businesses->removeKeyword($existing);
                }
            }
            foreach ($keywords as $keyword) {
                $this->businesses->addKeyword($business, $keyword);
            }

            $business->forceFill(['onboarding_step' => $this->advance($business, 5)])->save();
        });

        return $business;
    }

    /** Step 5. Starts the initial full scan and completes onboarding. */
    public function startInitialScan(Business $business, User $actor): Scan
    {
        $scan = $this->scans->start($business, $actor, ScanType::FullAudit, ScanTrigger::Onboarding);

        $business->forceFill(['status' => BusinessStatus::Active, 'onboarding_step' => null])->save();
        $this->audit->log('business.onboarding_completed', $business);

        return $scan;
    }

    /** @return array<string, string|null> */
    public function providerValues(BusinessDiscoveryCandidate $candidate): array
    {
        $website = $candidate->website_url;
        if ($website !== null && ! $this->urls->isSafe($website)) {
            $website = null; // Never adopt a provider URL that would fail our own URL rules.
        }

        return [
            'name' => $candidate->name,
            'phone' => $candidate->phone,
            'website_url' => $website,
            'address_line' => $candidate->address,
            'category' => $candidate->category,
        ];
    }

    private function advance(Business $business, int $step): ?int
    {
        return $business->isOnboarding() ? max($step, (int) $business->onboarding_step) : null;
    }
}
