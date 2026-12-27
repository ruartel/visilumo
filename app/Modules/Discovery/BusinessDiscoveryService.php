<?php

namespace App\Modules\Discovery;

use App\Models\Business;
use App\Models\BusinessDiscoveryCandidate;
use App\Modules\Discovery\Data\MatchResult;
use App\Modules\Discovery\Data\MatchSignal;
use App\Modules\Discovery\Exceptions\DiscoveryUnavailable;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\BusinessProfile;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Fakes\FakeBusinessDataProvider;
use App\Modules\Integrations\Support\UsageContext;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        private readonly ListingQueryParser $parser,
    ) {}

    /**
     * Automatic search from the business details. Results that share neither name, phone nor website with the
     * business are dropped: Google always returns something, and unrelated places only confuse.
     *
     * @return Collection<int, BusinessDiscoveryCandidate> sorted by confidence, best first
     *
     * @throws DiscoveryUnavailable
     */
    public function discover(Business $business): Collection
    {
        return $this->run($business, function () use ($business) {
            $found = [];
            foreach ($this->lookups($business) as $lookup) {
                foreach ($this->provider->findBusinesses($lookup) as $profile) {
                    $match = $this->match($business, $profile);
                    if ($this->isRelated($match)) {
                        $found[$profile->providerId] ??= [$profile, $match];
                    }
                }
                if (collect($found)->contains(fn (array $f) => $f[1]->band === MatchResult::HIGH)) {
                    break;
                }
            }

            return array_values($found);
        });
    }

    /**
     * Search by what the user typed (name, address, phone) or pasted (Google Maps link, place ID).
     * Everything found is shown, because the user knows what they are looking for.
     *
     * @return Collection<int, BusinessDiscoveryCandidate> sorted by confidence, best first
     *
     * @throws DiscoveryUnavailable
     */
    public function search(Business $business, string $input): Collection
    {
        return $this->run($business, function () use ($business, $input) {
            $query = $this->parser->parse($input);

            $profiles = $query->placeId !== null
                ? array_filter([$this->provider->getBusiness($query->placeId, $business->locale)])
                : ($query->isEmpty() ? [] : $this->provider->findBusinesses($this->lookup($business, $query->text, null, $query->latitude, $query->longitude, 500)));

            return array_map(fn (BusinessProfile $p) => [$p, $this->match($business, $p)], array_values($profiles));
        });
    }

    /**
     * The searches of one automatic run, most telling first: name and city, phone, then other names.
     *
     * @return list<BusinessLookup>
     */
    public function lookups(Business $business): array
    {
        $location = $business->primaryLocation()->first();
        $city = $this->city($business);
        $names = $business->allNames();
        $phone = Normalizer::phone($business->phone, $business->country_code ?? 'IL');

        $queries = [[array_shift($names), $city]];
        if ($phone !== null) {
            $queries[] = ['+'.$phone, null]; // E.164, as Text Search expects
        }
        foreach ($names as $name) {
            $queries[] = [$name, $city];
        }

        $latitude = $location?->latitude !== null ? (float) $location->latitude : null;
        $longitude = $location?->longitude !== null ? (float) $location->longitude : null;

        return array_map(
            fn (array $q) => $this->lookup($business, $q[0], $q[1], $latitude, $longitude),
            array_slice($queries, 0, max(1, (int) config('visilumo.discovery.max_name_lookups', 3))),
        );
    }

    /** Stored results of the provider in use; leftovers of another provider (such as demo data) are not offered. */
    public function candidates(Business $business): HasMany
    {
        return $business->discoveryCandidates()->where('provider', $this->isAvailable() ? $this->provider->key() : '');
    }

    /** Demo listings must never be offered as real ones. */
    public function isAvailable(): bool
    {
        return ! ($this->isDemo() && app()->isProduction());
    }

    public function isDemo(): bool
    {
        return $this->provider->key() === FakeBusinessDataProvider::KEY;
    }

    private function lookup(Business $business, string $text, ?string $city, ?float $latitude, ?float $longitude, int $radius = 20_000): BusinessLookup
    {
        return new BusinessLookup(
            name: $text,
            city: $city,
            phone: $business->phone,
            countryCode: $business->country_code ?? 'IL',
            locale: $business->locale,
            address: $business->primaryLocation()->first()?->address_line,
            websiteUrl: $business->website_url,
            category: $business->category,
            limit: (int) config('visilumo.discovery.candidates_per_lookup', 5),
            latitude: $latitude,
            longitude: $longitude,
            radiusMeters: $radius,
        );
    }

    private function city(Business $business): ?string
    {
        return $business->primaryLocation()->first()->city ?? ($business->service_areas[0] ?? null);
    }

    private function match(Business $business, BusinessProfile $profile): MatchResult
    {
        return $this->matcher->match($business, $profile, $this->city($business), $business->primaryLocation()->first()?->address_line);
    }

    private function isRelated(MatchResult $match): bool
    {
        return collect($match->signals)->contains(
            fn (MatchSignal $s) => in_array($s->key, ['name', 'phone', 'website'], true) && in_array($s->outcome, ['match', 'partial'], true),
        );
    }

    /**
     * @param  callable(): list<array{0: BusinessProfile, 1: MatchResult}>  $find
     * @return Collection<int, BusinessDiscoveryCandidate>
     *
     * @throws DiscoveryUnavailable
     */
    private function run(Business $business, callable $find): Collection
    {
        if (! $this->isAvailable()) {
            Log::warning('Listing search is not configured: the demo provider is active in production.');
            throw DiscoveryUnavailable::blocked();
        }

        $key = 'discovery:business:'.$business->getKey();
        $perDay = (int) config('visilumo.rate_limits.discovery_searches_per_business_per_day', 20);
        if (RateLimiter::tooManyAttempts($key, $perDay)) {
            throw DiscoveryUnavailable::rateLimited();
        }
        RateLimiter::hit($key, 86400);

        try {
            $found = $this->usage->runFor($business->organization_id, $this->usage->scanId(), $find, $business->getKey(), auth()->id());
        } catch (ApiCallBlocked) {
            throw DiscoveryUnavailable::blocked();
        }

        return DB::transaction(function () use ($business, $found) {
            // Replace earlier unselected results; keep the user's selection if any.
            $business->discoveryCandidates()->where('is_selected', false)->delete();

            foreach ($found as [$profile, $match]) {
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

            return $this->candidates($business)->orderByDesc('confidence')->orderBy('id')->get();
        });
    }
}
