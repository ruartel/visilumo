<?php

namespace Database\Seeders;

use App\Enums\KeywordIntent;
use App\Enums\OrganizationRole;
use App\Enums\ScanTrigger;
use App\Enums\ScanType;
use App\Http\Controllers\Businesses\BusinessInsightsController;
use App\Models\Business;
use App\Models\Plan;
use App\Models\User;
use App\Modules\Billing\EntitlementService;
use App\Modules\Businesses\BusinessGoalService;
use App\Modules\Businesses\BusinessService;
use App\Modules\Businesses\Data\BusinessData;
use App\Modules\Businesses\Data\KeywordData;
use App\Modules\Businesses\Data\LocationData;
use App\Modules\Geo\GeoQueryService;
use App\Modules\Geo\GeoRunService;
use App\Modules\Intelligence\IntelligenceService;
use App\Modules\Scans\ScanService;
use App\Modules\Tenancy\OrganizationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local/demo data only. All businesses are FICTIONAL and use reserved example.com
 * domains. Never run in production (DatabaseSeeder guards this).
 */
class DemoSeeder extends Seeder
{
    /** Fictional businesses in different categories (reserved example.com domains only). */
    private const BUSINESSES = [
        [
            'name' => 'מרפאת שיניים דוגמה', 'category' => 'מרפאת שיניים', 'locale' => 'he', 'city' => 'חיפה',
            'address' => 'רחוב הדוגמה 1', 'phone' => '04-0000000', 'website' => 'https://dental-demo.example.com',
            'keywords' => [['רופא שיניים בחיפה', 'local', 1], ['הלבנת שיניים חיפה', 'service', 2], ['מרפאת שיניים קרוב אליי', 'local', 2], ['מרפאת שיניים דוגמה', 'branded', 3]],
            'competitors' => [['מתחרה לדוגמה א', 'https://competitor-a.example.com']],
        ],
        [
            'name' => 'Demo Café Tel Aviv', 'category' => 'Café', 'locale' => 'en', 'city' => 'Tel Aviv-Yafo',
            'website' => 'https://cafe-demo.example.com',
            'keywords' => [['best coffee tel aviv', 'commercial', 1], ['brunch tel aviv', 'local', 2]],
        ],
        [
            'name' => 'משרד עורכי דין דוגמה', 'category' => 'עורך דין', 'locale' => 'he', 'city' => 'ירושלים',
            'website' => 'https://law-demo.example.com',
            'keywords' => [['עורך דין מקרקעין ירושלים', 'service', 1], ['עורך דין צוואות ירושלים', 'service', 2], ['איך עושים צוואה', 'informational', 3]],
        ],
        [
            'name' => 'אינסטלטור דוגמה', 'category' => 'אינסטלטור', 'locale' => 'he', 'city' => 'באר שבע',
            'phone' => '08-0000000', 'website' => null,
            'keywords' => [['אינסטלטור בבאר שבע', 'local', 1], ['פתיחת סתימות באר שבע', 'service', 1]],
        ],
    ];

    public function run(OrganizationService $organizations, BusinessService $businesses, TenantContext $tenant): void
    {
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@visilumo.test'],
            ['name' => 'Super Admin', 'password' => Hash::make('password'), 'locale' => 'he'],
        );
        $admin->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();

        $owner = User::query()->firstOrCreate(
            ['email' => 'owner@visilumo.test'],
            ['name' => 'דנה כהן', 'password' => Hash::make('password'), 'locale' => 'he'],
        );
        $owner->forceFill(['email_verified_at' => now()])->save();

        $viewer = User::query()->firstOrCreate(
            ['email' => 'viewer@visilumo.test'],
            ['name' => 'Viewer Demo', 'password' => Hash::make('password'), 'locale' => 'en'],
        );
        $viewer->forceFill(['email_verified_at' => now()])->save();

        if ($owner->organizations()->exists()) {
            return; // Already seeded.
        }

        $organization = $organizations->create($owner, 'סטודיו דוגמה בע"מ');

        // Upgrade the demo org to AGENCY so several businesses (and automatic scans) can be shown.
        $organization->activeSubscription()->first()?->update([
            'plan_id' => Plan::query()->where('code', Plan::AGENCY)->value('id'),
        ]);
        app(EntitlementService::class)->forget($organization);

        $organizations->addMember($organization, $viewer, OrganizationRole::Viewer, $owner);

        $tenant->runAs($organization, function () use ($businesses, $organization, $owner) {
            auth()->setUser($owner);

            foreach (self::BUSINESSES as $demo) {
                $business = $businesses->create($organization, $owner, new BusinessData(
                    name: $demo['name'],
                    category: $demo['category'],
                    description: $demo['locale'] === 'he' ? 'עסק לדוגמה בלבד. הנתונים אינם אמיתיים.' : 'Fictional demo business. Data is not real.',
                    websiteUrl: $demo['website'],
                    phone: $demo['phone'] ?? null,
                    locale: $demo['locale'],
                    primaryLocation: new LocationData(city: $demo['city'], addressLine: $demo['address'] ?? null),
                ));
                $business->forceFill(['is_demo' => true])->save();

                foreach ($demo['keywords'] as [$keyword, $intent, $priority]) {
                    $businesses->addKeyword($business, new KeywordData($keyword, KeywordIntent::from($intent), priority: $priority, locale: $demo['locale']));
                }
                foreach ($demo['competitors'] ?? [] as [$name, $url]) {
                    $businesses->addCompetitor($business, $name, $url);
                }

                // With the default fake drivers this produces SIMULATED results (labelled in the UI); it never
                // calls a paid API. Skipped when any real driver is configured.
                if ($this->onlyFakeDrivers()) {
                    try {
                        app(ScanService::class)->start($business, $owner, ScanType::Manual, ScanTrigger::Admin);
                    } catch (\Throwable) {
                        // Demo data stays usable without a scan.
                    }
                    $this->seedAiDemo($business, $owner, $demo['locale']);
                }
            }
        });
    }

    /**
     * Phase 3 demo: goals, GEO questions and (when the scan already finished, e.g. sync queue) a simulated
     * AI report and GEO run. Only with the fake AI provider, so it never costs money.
     */
    private function seedAiDemo(Business $business, User $owner, string $locale): void
    {
        if (config('visilumo.ai.default_provider', 'fake') !== 'fake') {
            return;
        }
        try {
            app(BusinessGoalService::class)->save($business, $owner, [
                'goals' => ['phone_inquiries' => 1, 'local_visibility' => 1, 'ai_visibility' => 2, 'reputation' => 2],
                'budget_range' => 'under_500', 'weekly_time' => '1_3h', 'tech_level' => 'basic', 'channels' => ['website', 'google_business_profile', 'whatsapp'],
            ]);
            app(GeoQueryService::class)->addSuggestions($business, $owner, $locale);
            if (BusinessInsightsController::latestScan($business)) {
                app(IntelligenceService::class)->request($business, $owner, $locale);
                app(GeoRunService::class)->start($business, $owner);
            }
        } catch (\Throwable) {
            // Demo AI data is optional (queue not processed yet, plan limits).
        }
    }

    private function onlyFakeDrivers(): bool
    {
        foreach ((array) config('visilumo.providers') as $driver) {
            if ($driver !== 'fake') {
                return false;
            }
        }

        return true;
    }
}
