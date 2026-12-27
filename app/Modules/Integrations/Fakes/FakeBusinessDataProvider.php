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
use Illuminate\Support\Facades\Cache;

/**
 * Deterministic, offline listings for local development and tests. Every value is Simulated.
 *
 * findBusinesses() returns three candidates so the discovery UI can be exercised:
 *  1. a close match (echoes the lookup's name, phone, website and city),
 *  2. a similarly named branch with different contact details (ambiguity),
 *  3. an unrelated business in the same city.
 * Listings are kept in the cache for 30 days so getBusiness() can return them again.
 */
class FakeBusinessDataProvider implements BusinessDataProviderInterface
{
    public const KEY = 'fake_business_data';

    public function __construct(private readonly ApiUsageRecorder $usage) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function findBusinesses(BusinessLookup $lookup): array
    {
        $this->usage->record('fake', 'business.find');

        $city = $lookup->city;
        $he = $lookup->locale === 'he';
        $seed = crc32(mb_strtolower($lookup->name.'|'.$city));

        $candidates = [
            [
                'name' => $lookup->name,
                'address' => trim(($lookup->address ? $lookup->address.', ' : '').($city ?? ''), ', ') ?: null,
                'phone' => $lookup->phone,
                'website' => $lookup->websiteUrl,
                'category' => $lookup->category,
            ],
            [
                'name' => $lookup->name.($he ? ' - סניף צפון' : ' - North branch'),
                'address' => $city ? ($he ? 'שדרות הדוגמה 50, ' : '50 Example Blvd, ').$city : null,
                'phone' => '03-'.str_pad((string) ($seed % 10_000_000), 7, '0', STR_PAD_LEFT),
                'website' => null,
                'category' => $lookup->category,
            ],
            [
                'name' => $he ? 'עסק מדומה '.($seed % 100) : 'Simulated Business '.($seed % 100),
                'address' => $city,
                'phone' => null,
                'website' => sprintf('https://listing%d.example.com', $seed % 1000),
                'category' => $lookup->category,
            ],
        ];

        $profiles = [];
        foreach (array_slice($candidates, 0, max(1, $lookup->limit)) as $data) {
            $id = 'fake_'.substr(hash('sha256', (string) json_encode($data)), 0, 24);
            Cache::put('fake_business_data:'.$id, $data, now()->addDays(30));
            $profiles[] = $this->profile($id, $data, crc32($id));
        }

        return $profiles;
    }

    public function getBusiness(string $providerId, string $locale = 'he'): ?BusinessProfile
    {
        $this->usage->record('fake', 'business.get');

        if (! str_starts_with($providerId, 'fake_')) {
            return null;
        }

        $data = Cache::get('fake_business_data:'.$providerId);

        return $this->profile($providerId, is_array($data) ? $data : ['name' => 'Simulated Business'], crc32($providerId));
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

    /** @param array<string, string|null> $data */
    private function profile(string $providerId, array $data, int $seed): BusinessProfile
    {
        return new BusinessProfile(
            providerId: $providerId,
            name: (string) ($data['name'] ?? 'Simulated Business'),
            provider: $this->key(),
            provenance: DataProvenance::Simulated,
            address: $data['address'] ?? null,
            phone: $data['phone'] ?? null,
            websiteUrl: $data['website'] ?? null,
            rating: round(3.5 + ($seed % 15) / 10, 1),
            reviewCount: 3 + $seed % 120,
            category: $data['category'] ?? null,
            categories: array_values(array_filter([$data['category'] ?? null])),
            businessStatus: 'OPERATIONAL',
            openingHours: $seed % 3 === 0 ? null : ['[Simulated] Sunday: 9:00 AM - 6:00 PM', '[Simulated] Monday: 9:00 AM - 6:00 PM'],
            mapsUrl: null,
            reviews: [
                new Review(5, '[Simulated review] Great service.', 'Simulated User A', new DateTimeImmutable('-10 days'), 'en'),
                new Review(4, '[Simulated review] Good, a bit slow.', 'Simulated User B', new DateTimeImmutable('-30 days'), 'en'),
            ],
        );
    }
}
