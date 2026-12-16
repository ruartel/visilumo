<?php

namespace App\Enums;

/** Every AI statement is labelled with what kind of claim it is. */
enum InsightKind: string
{
    case Verified = 'verified';
    case Interpretation = 'interpretation';
    case Estimate = 'estimate';
    case Hypothesis = 'hypothesis';
    case Missing = 'missing';
    case Recommendation = 'recommendation';

    public function label(): string
    {
        return __('ai.enums.insight_kind.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
