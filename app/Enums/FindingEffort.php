<?php

namespace App\Enums;

enum FindingEffort: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function label(): string
    {
        return __('findings.effort.'.$this->value);
    }
}
