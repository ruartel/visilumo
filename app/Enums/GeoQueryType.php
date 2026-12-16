<?php

namespace App\Enums;

/** GEO query families. Branded queries are scored separately and never inflate discovery visibility. */
enum GeoQueryType: string
{
    case LocalRecommendation = 'local_recommendation';
    case BestInCategory = 'best_in_category';
    case ServiceRecommendation = 'service_recommendation';
    case Comparison = 'comparison';
    case Branded = 'branded';
    case ProblemSolving = 'problem_solving';
    case PurchaseIntent = 'purchase_intent';
    case Informational = 'informational';

    public function label(): string
    {
        return __('ai.enums.geo_query_type.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isBranded(): bool
    {
        return $this === self::Branded;
    }
}
