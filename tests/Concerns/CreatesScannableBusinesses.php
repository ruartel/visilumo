<?php

namespace Tests\Concerns;

use App\Models\Business;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Businesses\BusinessService;
use App\Modules\Businesses\Data\BusinessData;
use App\Modules\Businesses\Data\LocationData;
use App\Modules\Discovery\BusinessDiscoveryService;
use App\Modules\Discovery\OnboardingService;
use App\Support\Tenancy\TenantContext;

trait CreatesScannableBusinesses
{
    /**
     * Creates a business (with primary location and keywords) the way the app does, optionally
     * linking the first discovered (fake) listing.
     *
     * @param  list<string>  $keywords
     */
    protected function makeBusiness(
        Organization $org,
        User $owner,
        array $keywords = ['רופא שיניים בחיפה', 'הלבנת שיניים חיפה', 'מרפאת שיניים קרוב אליי'],
        ?string $website = 'https://dental-test.example.com',
        bool $linkListing = true,
    ): Business {
        $tenant = app(TenantContext::class);

        $business = $tenant->runAs($org, function () use ($org, $owner, $keywords, $website, $linkListing) {
            $this->actingAs($owner);
            $service = app(BusinessService::class);
            $business = $service->create($org, $owner, new BusinessData(
                name: 'מרפאת שיניים בדיקה',
                category: 'מרפאת שיניים',
                websiteUrl: $website,
                phone: '04-1234567',
                locale: 'he',
                primaryLocation: new LocationData(city: 'חיפה', addressLine: 'הרצל 1'),
            ));
            foreach ($keywords as $keyword) {
                $service->addKeyword($business, $keyword);
            }
            if ($linkListing) {
                $candidate = app(BusinessDiscoveryService::class)->discover($business)->first();
                app(OnboardingService::class)->selectCandidate($business, $candidate);
            }

            return $business->fresh();
        });

        $tenant->clear();

        return $business;
    }
}
