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

    // Usage-based limits (counted per calendar month in usage_counters).
    case MonthlyScans = 'monthly_scans';
    case MonthlyAiVisibilityChecks = 'monthly_ai_visibility_checks';
    case MonthlyWebsiteAudits = 'monthly_website_audits';
    case MonthlyPdfReports = 'monthly_pdf_reports';

    // Boolean capabilities (limit 0 = disabled, any other value = enabled).
    case CompetitorMonitoring = 'competitor_monitoring';
    case ReputationAnalysis = 'reputation_analysis';
    case AiRecommendations = 'ai_recommendations';
    case ScheduledAudits = 'scheduled_audits';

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
