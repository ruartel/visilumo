<?php

namespace App\Modules\Scans\Steps;

use App\Enums\DataProvenance;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;

/** Reads the listing the user linked in discovery (rating, review count, contact completeness). */
class BusinessProfileStep implements ScanStepHandler
{
    public function __construct(private readonly BusinessDataProviderInterface $provider) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::BusinessProfile;
    }

    public function plannedCalls(Business $business): array
    {
        return $business->identity_provider_id ? [[$this->provider->key(), 'business.get', 1]] : [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $business->identity_provider_id) {
            throw new StepSkipped('no_listing');
        }

        if ($business->identity_provider !== $this->provider->key()) {
            throw new StepSkipped('provider_changed');
        }

        $profile = $this->provider->getBusiness($business->identity_provider_id, $business->locale);

        if (! $profile) {
            return ['found' => false, 'provenance' => DataProvenance::Missing->value];
        }

        return [
            'found' => true,
            'provider' => $profile->provider,
            'name' => $profile->name,
            'rating' => $profile->rating,
            'review_count' => $profile->reviewCount,
            'has_phone' => filled($profile->phone),
            'has_website' => filled($profile->websiteUrl),
            'has_address' => filled($profile->address),
            'has_category' => filled($profile->category),
            'provenance' => $profile->provenance->value,
        ];
    }
}
