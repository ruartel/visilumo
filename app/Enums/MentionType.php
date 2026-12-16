<?php

namespace App\Enums;

/** How an AI answer refers to an entity. Order of appearance is not a ranking. */
enum MentionType: string
{
    case Recommendation = 'recommendation';
    case Neutral = 'neutral';
    case Comparison = 'comparison';
    case Negative = 'negative';
    case Ambiguous = 'ambiguous';

    public function label(): string
    {
        return __('ai.enums.mention_type.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
