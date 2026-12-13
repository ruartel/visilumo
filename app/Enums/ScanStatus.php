<?php

namespace App\Enums;

enum ScanStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    /** Finished, but at least one step failed. Results that exist are still valid. */
    case Partial = 'partial';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Running], true);
    }

    public function hasResults(): bool
    {
        return in_array($this, [self::Completed, self::Partial], true);
    }

    public function label(): string
    {
        return __('scans.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Running => 'info',
            self::Completed => 'success',
            self::Partial => 'warning',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
