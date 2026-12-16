<?php

namespace App\Enums;

enum ScanStatus: string
{
    /** Created; the job chain has not been dispatched yet. */
    case Pending = 'pending';
    /** Dispatched to the queue, waiting for a worker. */
    case Queued = 'queued';
    case Running = 'running';
    /** Finished, but at least one step failed. Results that exist are still valid. */
    case PartiallyCompleted = 'partially_completed';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Queued, self::Running], true);
    }

    public function hasResults(): bool
    {
        return in_array($this, [self::Completed, self::PartiallyCompleted], true);
    }

    public function isRetryable(): bool
    {
        return in_array($this, [self::Failed, self::PartiallyCompleted, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return [self::Pending->value, self::Queued->value, self::Running->value];
    }

    public function label(): string
    {
        return __('scans.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Queued, self::Running => 'info',
            self::Completed => 'success',
            self::PartiallyCompleted => 'warning',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
