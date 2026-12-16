<?php

namespace App\Enums;

/** Action plan task status. */
enum TaskStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Dismissed = 'dismissed';
    case Deferred = 'deferred';

    public function label(): string
    {
        return __('ai.enums.task_status.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Statuses set by the user that a regenerated plan must never overwrite. */
    public function isUserDecided(): bool
    {
        return in_array($this, [self::Completed, self::Dismissed, self::Deferred, self::InProgress], true);
    }
}
