<?php

namespace App\Enums;

/** Action plan horizon buckets. */
enum TaskPhase: string
{
    case QuickWin = 'quick_win';
    case Week1 = 'week_1';
    case Days30 = 'days_30';
    case Days60 = 'days_60';
    case Days90 = 'days_90';

    public function label(): string
    {
        return __('ai.enums.task_phase.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
