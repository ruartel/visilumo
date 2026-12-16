<?php

namespace App\Enums;

/** Lifecycle across scans. */
enum RecommendationStatus: string
{
    case New = 'new';
    case Recurring = 'recurring';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return __('ai.enums.recommendation_status.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
