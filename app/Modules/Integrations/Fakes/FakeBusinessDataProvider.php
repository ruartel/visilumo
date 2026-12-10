<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\BusinessProfile;
use App\Modules\Integrations\Data\Review;
use App\Modules\Integrations\Data\ReviewCollection;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use DateTimeImmutable;

class FakeBusinessDataProvider implements BusinessDataProviderInterface
{
    public function __construct(private readonly ApiUsageRecorder $usage) {}

    public function key(): string
    {
        return 'fake_business_data';
    }

    public function findBusinesses(BusinessLookup $lookup): array
    {
        $this->usage->record('fake', 'business.find');

        return [
            new BusinessProfile(
                providerId: 'fake_'.substr(hash('sha256', $lookup->name.'|'.$lookup->city), 0, 16),
                name: $lookup->name,
                provider: $this->key(),
                provenance: DataProvenance::Simulated,
                address: $lookup->city,
                phone: $lookup->phone,
            ),
        ];
    }

    public function getBusiness(string $providerId, string $locale = 'he'): ?BusinessProfile
    {
        $this->usage->record('fake', 'business.get');

        if (! str_starts_with($providerId, 'fake_')) {
            return null;
        }

        return new BusinessProfile(
            providerId: $providerId,
            name: 'Simulated Business',
            provider: $this->key(),
            provenance: DataProvenance::Simulated,
            rating: 4.2,
            reviewCount: 3,
        );
    }

    public function getReviews(string $providerId, string $locale = 'he'): ReviewCollection
    {
        $this->usage->record('fake', 'business.reviews');

        $reviews = [
            new Review(5, '[Simulated review] Great service.', 'Simulated User A', new DateTimeImmutable('-10 days'), 'en'),
            new Review(4, '[Simulated review] Good, a bit slow.', 'Simulated User B', new DateTimeImmutable('-30 days'), 'en'),
            new Review(3, '[Simulated review] Average experience.', 'Simulated User C', new DateTimeImmutable('-60 days'), 'en'),
        ];

        return new ReviewCollection($providerId, $reviews, $this->key(), DataProvenance::Simulated, 4.0, 3);
    }
}
