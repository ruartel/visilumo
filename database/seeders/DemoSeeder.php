<?php

namespace Database\Seeders;

use App\Enums\OrganizationRole;
use App\Models\Plan;
use App\Models\User;
use App\Modules\Billing\EntitlementService;
use App\Modules\Businesses\BusinessService;
use App\Modules\Businesses\Data\BusinessData;
use App\Modules\Businesses\Data\LocationData;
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
    public function run(OrganizationService $organizations, BusinessService $businesses, TenantContext $tenant): void
    {
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@visibora.test'],
            ['name' => 'Super Admin', 'password' => Hash::make('password'), 'locale' => 'he'],
        );
        $admin->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();

        $owner = User::query()->firstOrCreate(
            ['email' => 'owner@visibora.test'],
            ['name' => 'דנה כהן', 'password' => Hash::make('password'), 'locale' => 'he'],
        );
        $owner->forceFill(['email_verified_at' => now()])->save();

        $viewer = User::query()->firstOrCreate(
            ['email' => 'viewer@visibora.test'],
            ['name' => 'Viewer Demo', 'password' => Hash::make('password'), 'locale' => 'en'],
        );
        $viewer->forceFill(['email_verified_at' => now()])->save();

        if ($owner->organizations()->exists()) {
            return; // Already seeded.
        }

        $organization = $organizations->create($owner, 'סטודיו דוגמה בע"מ');

        // Upgrade the demo org to BUSINESS so several businesses can be shown.
        $organization->activeSubscription()->first()?->update([
            'plan_id' => Plan::query()->where('code', Plan::BUSINESS)->value('id'),
        ]);
        app(EntitlementService::class)->forget($organization);

        $organizations->addMember($organization, $viewer, OrganizationRole::Viewer, $owner);

        $tenant->runAs($organization, function () use ($businesses, $organization, $owner) {
            $auth = auth();
            $auth->setUser($owner);

            $clinic = $businesses->create($organization, $owner, new BusinessData(
                name: 'מרפאת שיניים דוגמה',
                category: 'מרפאת שיניים',
                description: 'עסק לדוגמה בלבד. הנתונים אינם אמיתיים.',
                websiteUrl: 'https://dental-demo.example.com',
                phone: '04-0000000',
                locale: 'he',
                primaryLocation: new LocationData(city: 'חיפה', addressLine: 'רחוב הדוגמה 1'),
            ));
            foreach (['רופא שיניים בחיפה', 'הלבנת שיניים חיפה', 'מרפאת שיניים קרוב אליי'] as $keyword) {
                $businesses->addKeyword($clinic, $keyword);
            }
            $businesses->addCompetitor($clinic, 'מתחרה לדוגמה א', 'https://competitor-a.example.com');

            $cafe = $businesses->create($organization, $owner, new BusinessData(
                name: 'Demo Café Tel Aviv',
                category: 'Café',
                description: 'Fictional demo business.',
                websiteUrl: 'https://cafe-demo.example.com',
                locale: 'en',
                primaryLocation: new LocationData(city: 'Tel Aviv-Yafo'),
            ));
            $businesses->addKeyword($cafe, 'best coffee tel aviv', 'en');
            $businesses->addKeyword($cafe, 'בית קפה תל אביב', 'he');
        });
    }
}
