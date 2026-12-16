<?php

namespace App\Modules\Discovery;

use App\Models\Business;
use App\Models\BusinessDiscoveryCandidate;
use App\Modules\Discovery\Exceptions\DiscoveryUnavailable;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\BusinessProfile;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Support\UsageContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Searches the configured business-data provider for listings that may be the user's business
 * and scores each one with IdentityMatcher. Never selects a listing on the user's behalf.
 */
class BusinessDiscoveryService
{
    public function __construct(
        private readonly BusinessDataProviderInterface $provider,
        private readonly IdentityMatcher $matcher,
        private readonly UsageContext $usage,
    ) {}

    /**
     * @return Collection<int, BusinessDiscoveryCandidate> sorted by confidence, best first
     *
     * @throws DiscoveryUnavailable
     */
    public function discover(Business $business): Collection
    {
        $key = 'discovery:business:'.$business->getKey();
        $perDay = (int) config('visilumo.rate_limits.discovery_searches_per_business_per_day', 10);
        if (RateLimiter::tooManyAttempts($key, $perDay)) {
            throw DiscoveryUnavailable::rateLimited();
        }
        RateLimiter::hit($key, 86400);

        $location = $business->primaryLocation()->first();
        $city = $location->city ?? ($business->service_areas[0] ?? null);
        $address = $location?->address_line;

        $names = array_slice(
            array_values(array_unique(array_filter(array_merge([$business->name], $business->alternative_names ?? [])))),
            0,
            (int) config('visilumo.discovery.max_name_lookups', 3),
        );

        try {
            /** @var array<string, BusinessProfile> $profiles */
            $profiles = $this->usage->runFor($business->organization_id, $this->usage->scanId(), function () use ($names, $business, $city, $address) {
                $found = [];
                foreach ($names as $name) {
                    $lookup = new BusinessLookup(
                        name: $name,
                        city: $city,
                        phone: $business->phone,
                        countryCode: $business->country_code ?? 'IL',
                        locale: $business->locale,
                        address: $address,
                        websiteUrl: $business->website_url,
                        category: $business->category,
                        limit: (int) config('visilumo.discovery.candidates_per_lookup', 5),
                    );
                    foreach ($this->provider->findBusinesses($lookup) as $profile) {
                        $found[$profile->providerId] ??= $profile;
                    }
                }

                return $found;
            }, $business->getKey(), auth()->id());
        } catch (ApiCallBlocked) {
            throw DiscoveryUnavailable::blocked();
        }

        return DB::transaction(function () use ($business, $profiles, $city, $address) {
            // Replace earlier unselected results; keep the user's selection if any.
            $business->discoveryCandidates()->where('is_selected', false)->delete();

            foreach ($profiles as $profile) {
                $match = $this->matcher->match($business, $profile, $city, $address);

                $candidate = BusinessDiscoveryCandidate::query()->firstOrNew([
                    'business_id' => $business->getKey(),
                    'provider' => $profile->provider,
                    'provider_id' => $profile->providerId,
                ]);
                $candidate->organization_id = $business->organization_id;
                $candidate->fill([
                    'name' => mb_substr($profile->name, 0, 255),
                    'address' => $profile->address ? mb_substr($profile->address, 0, 255) : null,
                    'phone' => $profile->phone ? mb_substr($profile->phone, 0, 32) : null,
                    'website_url' => $profile->websiteUrl ? mb_substr($profile->websiteUrl, 0, 2048) : null,
                    'category' => $profile->category ? mb_substr($profile->category, 0, 255) : null,
                    'rating' => $profile->rating,
                    'review_count' => $profile->reviewCount,
                    'provenance' => $profile->provenance,
                    'confidence' => $match->confidence,
                    'confidence_band' => $match->band,
                    'match_breakdown' => $match->toArray(),
                ])->save();
            }

            return $business->discoveryCandidates()->orderByDesc('confidence')->orderBy('id')->get();
        });
    }
}
