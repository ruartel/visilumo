<?php

namespace App\Enums;

/** Recommendation categories shown to customers. */
enum RecommendationCategory: string
{
    case Seo = 'seo';
    case Geo = 'geo';
    case Website = 'website';
    case Performance = 'performance';
    case Reputation = 'reputation';
    case LocalVisibility = 'local_visibility';
    case Content = 'content';
    case Conversion = 'conversion';
    case BusinessProfile = 'business_profile';
    case CompetitorStrategy = 'competitor_strategy';

    public function label(): string
    {
        return __('ai.enums.recommendation_category.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
