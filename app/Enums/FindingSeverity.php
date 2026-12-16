<?php

namespace App\Enums;

enum FindingSeverity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }

    public function label(): string
    {
        return __('findings.severity.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Critical, self::High => 'danger',
            self::Medium => 'warning',
            self::Low, self::Info => 'gray',
        };
    }
}
