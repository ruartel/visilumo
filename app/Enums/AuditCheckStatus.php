<?php

namespace App\Enums;

enum AuditCheckStatus: string
{
    case Pass = 'pass';
    case Warn = 'warn';
    case Fail = 'fail';
    case NotApplicable = 'not_applicable';
    case NotCollected = 'not_collected';

    /** Points earned out of 1 for scoring; NULL = excluded from the score. */
    public function points(): ?float
    {
        return match ($this) {
            self::Pass => 1.0,
            self::Warn => 0.5,
            self::Fail => 0.0,
            default => null,
        };
    }

    public function label(): string
    {
        return __('website.check_status.'.$this->value);
    }
}
