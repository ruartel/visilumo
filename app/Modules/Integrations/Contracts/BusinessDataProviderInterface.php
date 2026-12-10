<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\BusinessProfile;
use App\Modules\Integrations\Data\ReviewCollection;

/**
 * Business listings and reviews (e.g. Google Places).
 * Respect provider caching/retention terms: store only identifiers that the terms allow.
 */
interface BusinessDataProviderInterface
{
    public function key(): string;

    /** @return list<BusinessProfile> */
    public function findBusinesses(BusinessLookup $lookup): array;

    public function getBusiness(string $providerId, string $locale = 'he'): ?BusinessProfile;

    public function getReviews(string $providerId, string $locale = 'he'): ReviewCollection;
}
