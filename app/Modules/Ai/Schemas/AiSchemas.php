<?php

namespace App\Modules\Ai\Schemas;

use App\Enums\AiTaskType;
use App\Enums\BusinessGoalType;
use App\Enums\ContentType;
use App\Enums\GeoQueryType;
use App\Enums\InsightKind;
use App\Enums\KeywordIntent;
use App\Enums\Level;
use App\Enums\MentionType;
use App\Enums\RecommendationCategory;
use App\Enums\RecommendationPriority;

/**
 * Output schemas per task, defined in code. They are the authority for validation: a prompt version's
 * stored output_schema is a documentation copy and can never loosen validation.
 *
 * Every object lists all its properties as required with additionalProperties=false, which is what
 * strict provider-native structured output modes expect; optional values use a nullable type.
 * Arrays named "evidence_ids" are checked against the evidence of the current business
 * (x-evidence: required = at least one valid id after filtering, optional = may be empty).
 */
class AiSchemas
{
    public const EVIDENCE_PATTERN = '^[a-z0-9][a-z0-9_.\-]{0,119}$';

    public const VERIFICATION_METHODS = ['repeat_scan', 'repeat_website_audit', 'repeat_pagespeed', 'check_listing', 'geo_run', 'manual_check'];

    public const COST_RANGES = ['free', 'low', 'medium', 'high', 'unknown'];

    public const TECH_LEVELS = ['none', 'basic', 'intermediate', 'advanced'];

    public const GAP_AREAS = ['search', 'website', 'reputation', 'content', 'ai_visibility', 'business_profile'];

    public const OPPORTUNITY_CATEGORIES = [
        'missing_service_pages', 'local_search_gap', 'content_gap', 'business_profile', 'information_inconsistency',
        'website_conversion', 'reputation', 'structured_data', 'competitor_differentiation', 'ai_discoverability',
    ];

    public const THEME_CATEGORIES = ['service_quality', 'communication', 'waiting_time', 'pricing', 'customer_experience', 'specific_service', 'other'];

    /** @return array<string, mixed>|null NULL = free-text task */
    public static function for(AiTaskType $task): ?array
    {
        return match ($task) {
            AiTaskType::BusinessSummary => self::object([
                'executive_summary' => self::str(1200),
                'strengths' => self::list(self::insight(), 3),
                'weaknesses' => self::list(self::insight(), 3),
                'priorities' => self::list(self::insight(), 3),
                'missing_information' => self::list(self::missing(), 6),
            ]),
            AiTaskType::BusinessIntelligence => self::object([
                'executive_summary' => self::str(1500),
                'strengths' => self::list(self::insight(), 6),
                'weaknesses' => self::list(self::insight(), 6),
                'problems' => self::list(self::insight(), 6),
                'competitive_advantages' => self::list(self::insight(), 5),
                'competitive_disadvantages' => self::list(self::insight(), 5),
                'growth_opportunities' => self::list(self::insight(), 6),
                'reputation_insights' => self::list(self::insight(), 5),
                'website_opportunities' => self::list(self::insight(), 5),
                'search_opportunities' => self::list(self::insight(), 5),
                'priorities' => self::list(self::insight(), 5),
                'missing_information' => self::list(self::missing(), 8),
            ]),
            AiTaskType::CompetitorAnalysis => self::object([
                'summary' => self::str(1200),
                'competitors' => self::list(self::object([
                    'competitor_ref' => ['type' => 'string', 'pattern' => '^c\.[0-9]+$', 'maxLength' => 20],
                    'strengths' => self::list(self::insight(), 4),
                    'weaknesses' => self::list(self::insight(), 4),
                ]), 5),
                'gaps' => self::list(self::object([
                    'area' => self::enum(self::GAP_AREAS),
                    'title' => self::str(160),
                    'detail' => self::str(600),
                    'kind' => self::enum(InsightKind::values()),
                    'evidence_ids' => self::evidence(true),
                ]), 8),
                'differentiation' => self::list(self::insight(), 5),
                'content_opportunities' => self::list(self::insight(), 5),
                'priorities' => self::list(self::insight(), 5),
            ]),
            AiTaskType::ReputationAnalysis => self::object([
                'summary' => self::str(1200),
                'themes' => self::list(self::object([
                    'title' => self::str(160),
                    'detail' => self::str(500),
                    'category' => self::enum(self::THEME_CATEGORIES),
                    'sentiment' => self::enum(['positive', 'negative', 'mixed']),
                    'review_count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000],
                    'evidence_ids' => self::evidence(true),
                ]), 12),
                'suggested_actions' => self::list(self::object([
                    'title' => self::str(160),
                    'detail' => self::str(600),
                    'evidence_ids' => self::evidence(false),
                ]), 6),
                'response_drafts' => self::list(self::object([
                    'review_ref' => ['type' => 'string', 'pattern' => '^r\.[0-9]+$', 'maxLength' => 10],
                    'draft' => self::str(1200),
                ]), 5),
            ]),
            AiTaskType::OpportunityDiscovery => self::object([
                'opportunities' => self::list(self::object([
                    'category' => self::enum(self::OPPORTUNITY_CATEGORIES),
                    'title' => self::str(160),
                    'description' => self::str(800),
                    'evidence_ids' => self::evidence(true),
                    'impact' => self::enum(Level::values()),
                    'effort' => self::enum(Level::values()),
                    'confidence' => self::enum(Level::values()),
                    'goal' => self::enum(BusinessGoalType::values(), true),
                    'suggested_implementation' => self::str(800),
                ]), 8),
            ]),
            AiTaskType::Recommendations => self::object([
                'recommendations' => self::list(self::object([
                    'title' => self::str(160),
                    'category' => self::enum(RecommendationCategory::values()),
                    'suggested_priority' => self::enum(RecommendationPriority::values()),
                    'impact' => self::enum(Level::values()),
                    'effort' => self::enum(Level::values()),
                    'confidence' => self::enum(Level::values()),
                    'problem' => self::str(600),
                    'business_impact' => self::str(600),
                    'recommended_action' => self::str(800),
                    'implementation_steps' => self::list(self::str(300), 8),
                    'evidence_ids' => self::evidence(true),
                    'verification_method' => self::enum(self::VERIFICATION_METHODS),
                    'cost_range' => self::enum(self::COST_RANGES),
                    'tech_level' => self::enum(self::TECH_LEVELS),
                    'goal' => self::enum(BusinessGoalType::values(), true),
                ]), 10),
            ]),
            AiTaskType::ContentGeneration => self::object([
                'content' => self::str(4000, 1),
                'notes' => self::list(self::str(300), 5),
                'claims_to_verify' => self::list(self::str(300), 5),
            ]),
            AiTaskType::BusinessAdvisor => self::object([
                'answer' => self::str(3000, 1),
                'evidence_ids' => self::evidence(false),
                'insufficient_data' => ['type' => 'boolean'],
                'suggested_followups' => self::list(self::str(200), 3),
            ]),
            AiTaskType::GeoQueryGeneration => self::object([
                'queries' => self::list(self::object([
                    'text' => self::str(300, 5),
                    'query_type' => self::enum(GeoQueryType::values()),
                    'locale' => self::enum(['he', 'en']),
                ]), 10),
            ]),
            AiTaskType::MentionExtraction => self::object([
                'businesses' => self::list(self::object([
                    'name' => self::str(120, 2),
                    'mention_type' => self::enum(MentionType::values()),
                    'excerpt' => self::str(300),
                ]), 15),
            ]),
            AiTaskType::KeywordSuggestion => self::object([
                'keywords' => self::list(self::object([
                    'keyword' => self::str(120, 2),
                    'intent' => self::enum(array_column(KeywordIntent::cases(), 'value')),
                    'reason' => self::str(300),
                ]), 15),
            ]),
            AiTaskType::ActionPlan => self::object([
                'notes' => self::list(self::str(300), 5),
            ]),
            AiTaskType::GeoVisibilityQuery => null,
        };
    }

    /** @return list<string> */
    public static function contentTypes(): array
    {
        return ContentType::values();
    }

    /**
     * The schema as sent to a provider: x-* annotations removed.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function forProvider(array $schema): array
    {
        $out = [];
        foreach ($schema as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'x-')) {
                continue;
            }
            $out[$key] = is_array($value) ? self::forProvider($value) : $value;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function insight(): array
    {
        return self::object([
            'title' => self::str(160, 2),
            'detail' => self::str(600),
            'kind' => self::enum(InsightKind::values()),
            'evidence_ids' => self::evidence(true),
            'confidence' => self::enum(Level::values()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function missing(): array
    {
        return self::object(['title' => self::str(160, 2), 'detail' => self::str(400)]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    public static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    /** @return array<string, mixed> */
    private static function str(int $max, int $min = 0): array
    {
        return array_filter(['type' => 'string', 'maxLength' => $max, 'minLength' => $min ?: null], fn ($v) => $v !== null);
    }

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    private static function enum(array $values, bool $nullable = false): array
    {
        return $nullable
            ? ['type' => ['string', 'null'], 'enum' => array_merge($values, [null])]
            : ['type' => 'string', 'enum' => $values];
    }

    /**
     * @param  array<string, mixed>  $items
     * @return array<string, mixed>
     */
    private static function list(array $items, int $max): array
    {
        return ['type' => 'array', 'items' => $items, 'maxItems' => $max];
    }

    /** @return array<string, mixed> */
    private static function evidence(bool $required): array
    {
        return [
            'type' => 'array',
            'items' => ['type' => 'string', 'pattern' => self::EVIDENCE_PATTERN, 'maxLength' => 120],
            'maxItems' => 8,
            'x-evidence' => $required ? 'required' : 'optional',
        ];
    }
}
