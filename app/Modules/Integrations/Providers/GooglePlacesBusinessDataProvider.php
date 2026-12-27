<?php

namespace App\Modules\Integrations\Providers;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\BusinessProfile;
use App\Modules\Integrations\Data\Review;
use App\Modules\Integrations\Data\ReviewCollection;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Http\ProviderCall;
use App\Modules\Integrations\Http\ProviderHttpClient;
use App\Modules\Integrations\Support\ProviderCredentials;
use DateTimeImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Google Places API (New): Text Search and Place Details.
 *
 * Based on the official documentation (verified 2026-12-13):
 *  - POST https://places.googleapis.com/v1/places:searchText, body textQuery/languageCode/regionCode/pageSize/
 *    includePureServiceAreaBusinesses/locationBias (verified 2026-12-27)
 *  - GET  https://places.googleapis.com/v1/places/{PLACE_ID}
 *  - headers X-Goog-Api-Key and X-Goog-FieldMask (comma separated, no spaces; "places." prefix for Text Search)
 * The field mask decides the billed SKU: phone, website, rating, userRatingCount and regularOpeningHours are
 * Enterprise fields, reviews are Enterprise + Atmosphere. Reviews are requested only when enabled in config.
 *
 * Storage: only the place ID may be stored indefinitely. Other content is kept only for the retention window in
 * config('visilumo.retention.google_places_content_days'); see docs/DATA_RETENTION.md. Display must carry
 * Google Maps attribution and review author attribution.
 */
class GooglePlacesBusinessDataProvider implements BusinessDataProviderInterface
{
    private const BASE_URL = 'https://places.googleapis.com/v1';

    private const SEARCH_FIELDS = [
        'places.id', 'places.displayName', 'places.formattedAddress', 'places.types', 'places.primaryType',
        'places.nationalPhoneNumber', 'places.internationalPhoneNumber', 'places.websiteUri', 'places.rating',
        'places.userRatingCount', 'places.businessStatus', 'places.googleMapsUri', 'places.location',
    ];

    private const DETAIL_FIELDS = [
        'id', 'displayName', 'formattedAddress', 'types', 'primaryType', 'nationalPhoneNumber', 'internationalPhoneNumber',
        'websiteUri', 'rating', 'userRatingCount', 'businessStatus', 'googleMapsUri', 'location', 'regularOpeningHours',
    ];

    public function __construct(
        private readonly ProviderHttpClient $http,
        private readonly ProviderCredentials $credentials,
    ) {}

    public function key(): string
    {
        return 'google_places';
    }

    public function findBusinesses(BusinessLookup $lookup): array
    {
        // No street address: with one, Text Search tends to return whatever is at or near that address.
        $textQuery = trim(implode(' ', array_filter([$lookup->name, $lookup->city])));
        $body = [
            'textQuery' => mb_substr($textQuery, 0, 250),
            'languageCode' => $lookup->locale,
            'regionCode' => strtoupper($lookup->countryCode),
            'pageSize' => max(1, min(20, $lookup->limit)),
            // Without this, businesses that hide their address (they visit customers or work online) are never returned.
            'includePureServiceAreaBusinesses' => true,
        ];
        if ($lookup->latitude !== null && $lookup->longitude !== null) {
            $body['locationBias'] = ['circle' => [
                'center' => ['latitude' => $lookup->latitude, 'longitude' => $lookup->longitude],
                'radius' => (float) max(1, min(50_000, $lookup->radiusMeters)),
            ]];
        }
        $apiKey = $this->credentials->get($this->key(), 'api_key');

        $data = $this->http->call(
            new ProviderCall($this->key(), 'business.find', $body, 'text_search'),
            fn (PendingRequest $client) => $client
                ->withHeaders(['X-Goog-Api-Key' => $apiKey, 'X-Goog-FieldMask' => implode(',', self::SEARCH_FIELDS)])
                ->post(self::BASE_URL.'/places:searchText', $body),
            function (Response $response) {
                $json = $response->json();
                if (! is_array($json)) {
                    throw new ProviderRequestFailed($this->key(), 'invalid_response');
                }

                // An empty object means no results.
                return ['places' => array_values(array_filter(
                    array_map(fn ($p) => is_array($p) ? $this->normalizePlace($p) : null, (array) ($json['places'] ?? [])),
                ))];
            },
        );

        return array_map(fn (array $p) => $this->profile($p, ['reviews', 'opening_hours']), $data['places']);
    }

    public function getBusiness(string $providerId, string $locale = 'he'): ?BusinessProfile
    {
        $place = $this->details($providerId, $locale);

        return $place ? $this->profile($place, $this->includeReviews() ? [] : ['reviews']) : null;
    }

    public function getReviews(string $providerId, string $locale = 'he'): ReviewCollection
    {
        $profile = $this->getBusiness($providerId, $locale);

        return new ReviewCollection(
            $providerId,
            $profile?->reviews ?? [],
            $this->key(),
            $profile ? DataProvenance::Verified : DataProvenance::Missing,
            $profile?->rating,
            $profile?->reviewCount,
        );
    }

    /** @return array<string, mixed>|null */
    private function details(string $placeId, string $locale): ?array
    {
        // Place IDs are opaque tokens; reject anything that could alter the request path.
        if (! preg_match('/^[A-Za-z0-9_-]{10,300}$/', $placeId)) {
            return null;
        }

        $fields = self::DETAIL_FIELDS;
        if ($this->includeReviews()) {
            $fields[] = 'reviews';
        }
        $apiKey = $this->credentials->get($this->key(), 'api_key');

        try {
            $data = $this->http->call(
                new ProviderCall($this->key(), 'business.get', ['id' => $placeId, 'lang' => $locale, 'fields' => $fields], 'place_details'),
                fn (PendingRequest $client) => $client
                    ->withHeaders(['X-Goog-Api-Key' => $apiKey, 'X-Goog-FieldMask' => implode(',', $fields)])
                    ->get(self::BASE_URL.'/places/'.$placeId, ['languageCode' => $locale]),
                function (Response $response) {
                    $json = $response->json();
                    if (! is_array($json) || ! isset($json['id'])) {
                        throw new ProviderRequestFailed($this->key(), 'invalid_response');
                    }

                    return $this->normalizePlace($json);
                },
            );
        } catch (ProviderRequestFailed $e) {
            if ($e->httpStatus === 404) {
                return null; // Place no longer exists.
            }
            throw $e;
        }

        return $data;
    }

    private function includeReviews(): bool
    {
        return (bool) config('visilumo.google_places.include_reviews', false);
    }

    /**
     * Provider-neutral array (also what may be cached). Unknown or missing fields become NULL.
     *
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function normalizePlace(array $p): ?array
    {
        if (! isset($p['id']) || ! is_string($p['id'])) {
            return null;
        }

        return [
            'id' => $p['id'],
            'name' => is_array($p['displayName'] ?? null) ? ($p['displayName']['text'] ?? null) : null,
            'address' => $p['formattedAddress'] ?? null,
            'types' => array_values(array_filter((array) ($p['types'] ?? []), 'is_string')),
            'primary_type' => $p['primaryType'] ?? null,
            'phone' => $p['nationalPhoneNumber'] ?? $p['internationalPhoneNumber'] ?? null,
            'website' => $p['websiteUri'] ?? null,
            'rating' => isset($p['rating']) && is_numeric($p['rating']) ? (float) $p['rating'] : null,
            'review_count' => isset($p['userRatingCount']) && is_numeric($p['userRatingCount']) ? (int) $p['userRatingCount'] : null,
            'business_status' => $p['businessStatus'] ?? null,
            'maps_url' => $p['googleMapsUri'] ?? null,
            'lat' => $p['location']['latitude'] ?? null,
            'lng' => $p['location']['longitude'] ?? null,
            'hours' => isset($p['regularOpeningHours']['weekdayDescriptions'])
                ? array_values(array_filter((array) $p['regularOpeningHours']['weekdayDescriptions'], 'is_string')) : null,
            'reviews' => array_values(array_map(fn ($r) => [
                'rating' => (int) ($r['rating'] ?? 0),
                'text' => $r['text']['text'] ?? null,
                'language' => $r['text']['languageCode'] ?? null,
                'author' => $r['authorAttribution']['displayName'] ?? null,
                'author_url' => $r['authorAttribution']['uri'] ?? null,
                'author_photo' => $r['authorAttribution']['photoUri'] ?? null,
                'relative_time' => $r['relativePublishTimeDescription'] ?? null,
                'published_at' => $r['publishTime'] ?? null,
                'url' => $r['googleMapsUri'] ?? null,
            ], array_filter((array) ($p['reviews'] ?? []), 'is_array'))),
        ];
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  list<string>  $restricted
     */
    private function profile(array $p, array $restricted): BusinessProfile
    {
        $reviews = [];
        foreach ($p['reviews'] ?? [] as $r) {
            try {
                $published = $r['published_at'] ? new DateTimeImmutable($r['published_at']) : null;
            } catch (Throwable) {
                $published = null;
            }
            $reviews[] = new Review(
                rating: (int) $r['rating'], text: $r['text'], authorName: $r['author'], publishedAt: $published,
                language: $r['language'], authorUrl: $r['author_url'], authorPhotoUrl: $r['author_photo'],
                relativeTime: $r['relative_time'], sourceUrl: $r['url'],
            );
        }

        return new BusinessProfile(
            providerId: $p['id'],
            name: (string) ($p['name'] ?? ''),
            provider: $this->key(),
            provenance: DataProvenance::Verified,
            address: $p['address'],
            phone: $p['phone'],
            websiteUrl: $p['website'],
            rating: $p['rating'],
            reviewCount: $p['review_count'],
            category: $p['primary_type'] ?? ($p['types'][0] ?? null),
            categories: $p['types'] ?? [],
            latitude: is_numeric($p['lat']) ? (float) $p['lat'] : null,
            longitude: is_numeric($p['lng']) ? (float) $p['lng'] : null,
            businessStatus: $p['business_status'],
            openingHours: $p['hours'],
            mapsUrl: $p['maps_url'],
            reviews: $reviews,
            restricted: $restricted,
        );
    }
}
