<?php

namespace Database\Seeders;

use App\Enums\Feature;
use App\Enums\PlanBillingType;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Initial plans. Idempotent: existing plans (matched by code) are NOT overwritten,
 * because prices and limits are managed from the admin panel after the first deploy.
 *
 * Annual prices and all feature limits below are starting assumptions (see docs/BILLING.md).
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->plans() as $definition) {
            $limits = $definition['limits'];
            unset($definition['limits']);

            $plan = Plan::query()->firstOrCreate(['code' => $definition['code']], $definition);

            // New plans get every limit. Existing plans only get limits for features they do not have yet
            // (e.g. Phase 3 AI features); values edited in the admin panel are never overwritten.
            $existing = $plan->wasRecentlyCreated ? [] : $plan->featureLimits()->pluck('feature')->all();
            foreach ($limits as $feature => $value) {
                if (! in_array($feature, $existing, true)) {
                    $plan->featureLimits()->create(['feature' => $feature, 'limit_value' => $value]);
                }
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function plans(): array
    {
        $f = fn (Feature $feature) => $feature->value;

        return [
            [
                'code' => Plan::FREE,
                'name' => ['he' => 'חינם', 'en' => 'Free'],
                'description' => ['he' => 'בדיקה ראשונית ומוגבלת של העסק.', 'en' => 'A limited initial business audit.'],
                'billing_type' => PlanBillingType::Free,
                'is_default' => true,
                'sort_order' => 1,
                'limits' => [
                    $f(Feature::MaxBusinesses) => 1, $f(Feature::MaxTeamMembers) => 1, $f(Feature::MaxLocationsPerBusiness) => 1,
                    $f(Feature::MaxKeywordsPerBusiness) => 5, $f(Feature::MaxCompetitorsPerBusiness) => 0,
                    $f(Feature::MonthlyScans) => 1, $f(Feature::MonthlyAiVisibilityChecks) => 1, $f(Feature::MonthlyWebsiteAudits) => 1,
                    $f(Feature::MonthlyPdfReports) => 0,
                    $f(Feature::CompetitorMonitoring) => 0, $f(Feature::ReputationAnalysis) => 0,
                    $f(Feature::AiRecommendations) => 1, $f(Feature::ScheduledAudits) => 0,
                    $f(Feature::MaxPagesPerAudit) => 1, $f(Feature::MaxResultsPerQuery) => 10, $f(Feature::MonthlyPagespeedRequests) => 2,
                    $f(Feature::MonthlyAiAnalyses) => 1, $f(Feature::FullAiAnalysis) => 0, $f(Feature::MaxVisibleRecommendations) => 3,
                    $f(Feature::MaxGeoQueriesPerBusiness) => 1, $f(Feature::MaxGeoProviders) => 1, $f(Feature::GeoSamplesPerQuery) => 1,
                    $f(Feature::MonthlyAdvisorMessages) => 0, $f(Feature::MonthlyContentGenerations) => 0, $f(Feature::ActionPlanHorizonDays) => 0,
                    $f(Feature::AiCompetitorIntelligence) => 0, $f(Feature::AiBudgetMicrosPerMonth) => 50_000,
                    $f(Feature::ScanFrequencyDays) => 0, $f(Feature::ApiBudgetMicrosPerMonth) => 200_000,
                ],
            ],
            [
                'code' => Plan::REPORT,
                'name' => ['he' => 'דוח חד-פעמי', 'en' => 'One-time report'],
                'description' => ['he' => 'דוח נראות מלא אחד, ללא מנוי.', 'en' => 'One full visibility report, no subscription.'],
                'billing_type' => PlanBillingType::OneTime,
                'price_one_time_minor' => 3900,
                'sort_order' => 2,
                'limits' => [
                    $f(Feature::MaxBusinesses) => 1, $f(Feature::MaxTeamMembers) => 1, $f(Feature::MaxLocationsPerBusiness) => 1,
                    $f(Feature::MaxKeywordsPerBusiness) => 10, $f(Feature::MaxCompetitorsPerBusiness) => 3,
                    $f(Feature::MonthlyScans) => 1, $f(Feature::MonthlyAiVisibilityChecks) => 3, $f(Feature::MonthlyWebsiteAudits) => 1,
                    $f(Feature::MonthlyPdfReports) => 1,
                    $f(Feature::CompetitorMonitoring) => 1, $f(Feature::ReputationAnalysis) => 1,
                    $f(Feature::AiRecommendations) => 1, $f(Feature::ScheduledAudits) => 0,
                    $f(Feature::MaxPagesPerAudit) => 5, $f(Feature::MaxResultsPerQuery) => 20, $f(Feature::MonthlyPagespeedRequests) => 10,
                    $f(Feature::MonthlyAiAnalyses) => 1, $f(Feature::FullAiAnalysis) => 1, $f(Feature::MaxVisibleRecommendations) => null,
                    $f(Feature::MaxGeoQueriesPerBusiness) => 3, $f(Feature::MaxGeoProviders) => 1, $f(Feature::GeoSamplesPerQuery) => 1,
                    $f(Feature::MonthlyAdvisorMessages) => 0, $f(Feature::MonthlyContentGenerations) => 3, $f(Feature::ActionPlanHorizonDays) => 30,
                    $f(Feature::AiCompetitorIntelligence) => 1, $f(Feature::AiBudgetMicrosPerMonth) => 500_000,
                    $f(Feature::ScanFrequencyDays) => 0, $f(Feature::ApiBudgetMicrosPerMonth) => 1_000_000,
                ],
            ],
            [
                'code' => Plan::PRO,
                'name' => ['he' => 'פרו', 'en' => 'Pro'],
                'description' => ['he' => 'מעקב שוטף לעסק אחד.', 'en' => 'Ongoing monitoring for one business.'],
                'billing_type' => PlanBillingType::Recurring,
                'price_monthly_minor' => 7900,
                'price_annual_minor' => 79000,
                'sort_order' => 3,
                'limits' => [
                    $f(Feature::MaxBusinesses) => 1, $f(Feature::MaxTeamMembers) => 3, $f(Feature::MaxLocationsPerBusiness) => 3,
                    $f(Feature::MaxKeywordsPerBusiness) => 25, $f(Feature::MaxCompetitorsPerBusiness) => 5,
                    $f(Feature::MonthlyScans) => 30, $f(Feature::MonthlyAiVisibilityChecks) => 30, $f(Feature::MonthlyWebsiteAudits) => 4,
                    $f(Feature::MonthlyPdfReports) => 4,
                    $f(Feature::CompetitorMonitoring) => 1, $f(Feature::ReputationAnalysis) => 1,
                    $f(Feature::AiRecommendations) => 1, $f(Feature::ScheduledAudits) => 1,
                    $f(Feature::MaxPagesPerAudit) => 5, $f(Feature::MaxResultsPerQuery) => 20, $f(Feature::MonthlyPagespeedRequests) => 60,
                    $f(Feature::MonthlyAiAnalyses) => 4, $f(Feature::FullAiAnalysis) => 1, $f(Feature::MaxVisibleRecommendations) => null,
                    $f(Feature::MaxGeoQueriesPerBusiness) => 5, $f(Feature::MaxGeoProviders) => 2, $f(Feature::GeoSamplesPerQuery) => 2,
                    $f(Feature::MonthlyAdvisorMessages) => 20, $f(Feature::MonthlyContentGenerations) => 10, $f(Feature::ActionPlanHorizonDays) => 90,
                    $f(Feature::AiCompetitorIntelligence) => 1, $f(Feature::AiBudgetMicrosPerMonth) => 2_000_000,
                    $f(Feature::ScanFrequencyDays) => 7, $f(Feature::ApiBudgetMicrosPerMonth) => 3_000_000,
                ],
            ],
            [
                'code' => Plan::BUSINESS,
                'name' => ['he' => 'ביזנס', 'en' => 'Business'],
                'description' => ['he' => 'לעסקים עם כמה סניפים או מותגים.', 'en' => 'For businesses with several locations or brands.'],
                'billing_type' => PlanBillingType::Recurring,
                'price_monthly_minor' => 14900,
                'price_annual_minor' => 149000,
                'sort_order' => 4,
                'limits' => [
                    $f(Feature::MaxBusinesses) => 3, $f(Feature::MaxTeamMembers) => 10, $f(Feature::MaxLocationsPerBusiness) => 10,
                    $f(Feature::MaxKeywordsPerBusiness) => 100, $f(Feature::MaxCompetitorsPerBusiness) => 10,
                    $f(Feature::MonthlyScans) => 150, $f(Feature::MonthlyAiVisibilityChecks) => 150, $f(Feature::MonthlyWebsiteAudits) => 15,
                    $f(Feature::MonthlyPdfReports) => 15,
                    $f(Feature::CompetitorMonitoring) => 1, $f(Feature::ReputationAnalysis) => 1,
                    $f(Feature::AiRecommendations) => 1, $f(Feature::ScheduledAudits) => 1,
                    $f(Feature::MaxPagesPerAudit) => 20, $f(Feature::MaxResultsPerQuery) => 50, $f(Feature::MonthlyPagespeedRequests) => 300,
                    $f(Feature::MonthlyAiAnalyses) => 8, $f(Feature::FullAiAnalysis) => 1, $f(Feature::MaxVisibleRecommendations) => null,
                    $f(Feature::MaxGeoQueriesPerBusiness) => 15, $f(Feature::MaxGeoProviders) => 3, $f(Feature::GeoSamplesPerQuery) => 2,
                    $f(Feature::MonthlyAdvisorMessages) => 60, $f(Feature::MonthlyContentGenerations) => 30, $f(Feature::ActionPlanHorizonDays) => 90,
                    $f(Feature::AiCompetitorIntelligence) => 1, $f(Feature::AiBudgetMicrosPerMonth) => 6_000_000,
                    $f(Feature::ScanFrequencyDays) => 7, $f(Feature::ApiBudgetMicrosPerMonth) => 10_000_000,
                ],
            ],
            [
                'code' => Plan::AGENCY,
                'name' => ['he' => 'סוכנות', 'en' => 'Agency'],
                'description' => ['he' => 'לסוכנויות שיווק. תמחור ומגבלות מותאמים.', 'en' => 'For marketing agencies. Custom pricing and limits.'],
                'billing_type' => PlanBillingType::Custom,
                'sort_order' => 5,
                'limits' => [
                    $f(Feature::MaxBusinesses) => 25, $f(Feature::MaxTeamMembers) => 25, $f(Feature::MaxLocationsPerBusiness) => 25,
                    $f(Feature::MaxKeywordsPerBusiness) => 200, $f(Feature::MaxCompetitorsPerBusiness) => 20,
                    $f(Feature::MonthlyScans) => 1000, $f(Feature::MonthlyAiVisibilityChecks) => 1000, $f(Feature::MonthlyWebsiteAudits) => 100,
                    $f(Feature::MonthlyPdfReports) => 100,
                    $f(Feature::CompetitorMonitoring) => 1, $f(Feature::ReputationAnalysis) => 1,
                    $f(Feature::AiRecommendations) => 1, $f(Feature::ScheduledAudits) => 1,
                    $f(Feature::MaxPagesPerAudit) => 20, $f(Feature::MaxResultsPerQuery) => 50, $f(Feature::MonthlyPagespeedRequests) => 2000,
                    $f(Feature::MonthlyAiAnalyses) => 50, $f(Feature::FullAiAnalysis) => 1, $f(Feature::MaxVisibleRecommendations) => null,
                    $f(Feature::MaxGeoQueriesPerBusiness) => 25, $f(Feature::MaxGeoProviders) => 3, $f(Feature::GeoSamplesPerQuery) => 3,
                    $f(Feature::MonthlyAdvisorMessages) => 300, $f(Feature::MonthlyContentGenerations) => 150, $f(Feature::ActionPlanHorizonDays) => 90,
                    $f(Feature::AiCompetitorIntelligence) => 1, $f(Feature::AiBudgetMicrosPerMonth) => 30_000_000,
                    $f(Feature::ScanFrequencyDays) => 1, $f(Feature::ApiBudgetMicrosPerMonth) => 50_000_000,
                ],
            ],
        ];
    }
}
