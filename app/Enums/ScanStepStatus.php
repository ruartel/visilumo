<?php

namespace App\Enums;

enum ScanStepStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    /** Could not run for a known reason (no website, plan, quota, API blocked). Not an error. */
    case Skipped = 'skipped';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Skipped, self::Failed], true);
    }

    public function label(): string
    {
        return __('scans.step_status.'.$this->value);
    }
}
