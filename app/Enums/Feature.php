<?php

namespace App\Enums;

/**
 * Configurable plan feature limits. Values are stored per plan in
 * plan_feature_limits and may be overridden per organization.
 */
enum Feature: string
{
    // Count-based limits (checked against current row counts).
    case MaxBusinesses = 'max_businesses';
    case MaxTeamMembers = 'max_team_members';
    case MaxLocationsPerBusiness = 'max_locations_per_business';
    case MaxKeywordsPerBusiness = 'max_keywords_per_business';
    case MaxCompetitorsPerBusiness = 'max_competitors_per_business';
    // Per-scan scope limits.
    case MaxPagesPerAudit = 'max_pages_per_audit';
    case MaxResultsPerQuery = 'max_results_per_query';
    // Minimum days between scheduled scans of one business (NULL = no automatic scans).
    case ScanFrequencyDays = 'scan_frequency_days';
    // Monthly external API budget per organization in micro-USD (enforced by ApiBudgetService).
    case ApiBudgetMicrosPerMonth = 'api_budget_micros_per_month';
    // Phase 3 (AI): count and scope limits.
    case MaxGeoQueriesPerBusiness = 'max_geo_queries_per_business';
    case MaxGeoProviders = 'max_geo_providers';
    case GeoSamplesPerQuery = 'geo_samples_per_query';
    case MaxVisibleRecommendations = 'max_visible_recommendations';
    case ActionPlanHorizonDays = 'action_plan_horizon_days';
    // Monthly AI spend cap per organization in micro-USD (on top of the shared API budget).
    case AiBudgetMicrosPerMonth = 'ai_budget_micros_per_month';

    // Usage-based limits (counted per calendar month in usage_counters).
    case MonthlyScans = 'monthly_scans';
    case MonthlyAiVisibilityChecks = 'monthly_ai_visibility_checks';
    case MonthlyWebsiteAudits = 'monthly_website_audits';
    case MonthlyPdfReports = 'monthly_pdf_reports';
    case MonthlyPagespeedRequests = 'monthly_pagespeed_requests';
    case MonthlyAiAnalyses = 'monthly_ai_analyses';
    case MonthlyAdvisorMessages = 'monthly_advisor_messages';
    case MonthlyContentGenerations = 'monthly_content_generations';
    // Each GEO provider request (query x provider x sample) counts as one AI visibility check.

    // Boolean capabilities (limit 0 = disabled, any other value = enabled).
    case CompetitorMonitoring = 'competitor_monitoring';
    case ReputationAnalysis = 'reputation_analysis';
    case AiRecommendations = 'ai_recommendations';
    case ScheduledAudits = 'scheduled_audits';
    case AiCompetitorIntelligence = 'ai_competitor_intelligence';
    case FullAiAnalysis = 'full_ai_analysis';

    public function isMonthlyUsage(): bool
    {
        return str_starts_with($this->value, 'monthly_');
    }

    public function isBoolean(): bool
    {
        return in_array($this, [
            self::CompetitorMonitoring,
            self::ReputationAnalysis,
            self::AiRecommendations,
            self::ScheduledAudits,
            self::AiCompetitorIntelligence,
            self::FullAiAnalysis,
        ], true);
    }

    public function label(): string
    {
        return __('features.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
