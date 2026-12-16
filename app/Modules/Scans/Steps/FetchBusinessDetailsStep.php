<?php

namespace App\Modules\Scans\Steps;

use App\Enums\DataAvailability as A;
use App\Enums\DataProvenance;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Evidence\EvidenceWriter;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessProfile;

/**
 * Reads the linked listing and stores profile and reputation evidence. Listing content from providers
 * that restrict storage expires (EvidenceWriter::placesExpiry); the review sample is never treated as
 * the full review history. Nothing is assumed about Google Business Profile analytics (not accessible).
 */
class FetchBusinessDetailsStep implements ScanStepHandler
{
    public function __construct(
        private readonly BusinessDataProviderInterface $provider,
        private readonly EvidenceWriter $evidence,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::FetchBusinessDetails;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return $business->identity_provider_id ? [[$this->provider->key(), 'business.get', 1]] : [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        if (! $business->identity_provider_id) {
            $this->evidence->put($scan, 'profile', 'listing.found', null, A::NotCollected, DataProvenance::Missing);
            throw new StepSkipped('no_listing');
        }

        if ($business->identity_provider !== $this->provider->key()) {
            throw new StepSkipped('provider_changed');
        }

        $profile = $this->provider->getBusiness($business->identity_provider_id, $business->locale);

        if (! $profile) {
            $this->evidence->put($scan, 'profile', 'listing.found', false, A::Missing, DataProvenance::Verified, ['provider' => $this->provider->key()]);

            return ['found' => false];
        }

        $this->store($scan, $profile);

        return [
            'found' => true,
            'provider' => $profile->provider,
            'provenance' => $profile->provenance->value,
        ];
    }

    private function store(Scan $scan, BusinessProfile $p): void
    {
        $meta = [
            'provider' => $p->provider,
            'source_url' => $p->mapsUrl,
            'evidence_ref' => 'listing:'.mb_substr($p->providerId, 0, 50),
            'expires_at' => EvidenceWriter::placesExpiry($p->provider),
        ];
        $put = fn (string $category, string $metric, mixed $value, string $field = '') => $this->evidence->put(
            $scan, $category, $metric, $value,
            $value !== null ? A::Available : ($field !== '' && $p->isRestricted($field) ? A::Restricted : A::Missing),
            $p->provenance, $meta,
        );

        $put('profile', 'listing.found', true);
        $put('profile', 'listing.name', $p->name ?: null);
        $put('profile', 'listing.address', $p->address);
        $put('profile', 'listing.phone', $p->phone);
        $put('profile', 'listing.website', $p->websiteUrl);
        $put('profile', 'listing.category', $p->category);
        $put('profile', 'listing.opening_hours', $p->openingHours ? count($p->openingHours) : null, 'opening_hours');
        $put('profile', 'listing.business_status', $p->businessStatus);
        $put('reputation', 'reputation.rating', $p->rating);
        $put('reputation', 'reputation.review_count', $p->reviewCount);

        // A sample of at most a few reviews: rating distribution only, with author attribution kept for display.
        $sample = array_map(fn ($r) => [
            'rating' => $r->rating,
            'text' => $r->text !== null ? mb_substr($r->text, 0, 500) : null,
            'author' => $r->authorName,
            'author_url' => $r->authorUrl,
            'relative_time' => $r->relativeTime,
        ], array_slice($p->reviews, 0, 5));
        $this->evidence->put(
            $scan, 'reputation', 'reputation.review_sample', $sample ?: null,
            $sample !== [] ? A::Available : ($p->isRestricted('reviews') ? A::Restricted : A::Missing),
            $p->provenance, $meta + ['confidence' => 50],
        );
    }
}
