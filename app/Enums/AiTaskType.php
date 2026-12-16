<?php

namespace App\Enums;

/** Units of AI work; each has a route (provider/model/limits), a prompt and an output schema. */
enum AiTaskType: string
{
    case BusinessSummary = 'business_summary';
    case BusinessIntelligence = 'business_intelligence';
    case CompetitorAnalysis = 'competitor_analysis';
    case ReputationAnalysis = 'reputation_analysis';
    case OpportunityDiscovery = 'opportunity_discovery';
    case Recommendations = 'recommendations';
    case ActionPlan = 'action_plan';
    case KeywordSuggestion = 'keyword_suggestion';
    case ContentGeneration = 'content_generation';
    case BusinessAdvisor = 'business_advisor';
    case GeoQueryGeneration = 'geo_query_generation';
    case GeoVisibilityQuery = 'geo_visibility_query';
    case MentionExtraction = 'mention_extraction';

    public function label(): string
    {
        return __('ai.enums.ai_task_type.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
