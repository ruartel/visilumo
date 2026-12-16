<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Contracts\CompetitorDiscoveryProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\CompetitorCandidate;
use App\Modules\Integrations\Data\CompetitorDiscoveryRequest;

/**
 * Finds businesses of the same category in the same area through the bound business-data provider
 * (Google Places when enabled, the fake provider otherwise). One text search per call.
 */
class ListingsCompetitorDiscovery implements CompetitorDiscoveryProviderInterface
{
    public function __construct(private readonly BusinessDataProviderInterface $listings) {}

    public function key(): string
    {
        return 'listings:'.$this->listings->key();
    }

    public function discover(CompetitorDiscoveryRequest $request): array
    {
        $area = $request->city ?? ($request->serviceAreas[0] ?? null);
        if ($request->category === '' || $area === null) {
            return [];
        }

        $profiles = $this->listings->findBusinesses(new BusinessLookup(
            name: $request->category,
            city: $area,
            countryCode: $request->countryCode,
            locale: $request->locale,
            category: $request->category,
            limit: $request->limit,
        ));

        $out = [];
        foreach ($profiles as $profile) {
            $distance = null;
            if ($request->latitude !== null && $request->longitude !== null && $profile->latitude !== null && $profile->longitude !== null) {
                $distance = $this->haversineKm($request->latitude, $request->longitude, $profile->latitude, $profile->longitude);
            }
            $out[] = new CompetitorCandidate(
                name: $profile->name,
                source: 'listing',
                provenance: $profile->provenance,
                websiteUrl: $profile->websiteUrl,
                provider: $profile->provider,
                providerId: $profile->providerId,
                categories: array_values(array_unique(array_filter(array_merge([$profile->category], $profile->categories)))),
                rating: $profile->rating,
                reviewCount: $profile->reviewCount,
                distanceKm: $distance,
                city: $area,
            );
        }

        return $out;
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
    }
}
