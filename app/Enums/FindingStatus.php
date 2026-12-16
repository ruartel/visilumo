<?php

namespace App\Enums;

enum FindingStatus: string
{
    case Open = 'open';
    case Dismissed = 'dismissed';
    case Resolved = 'resolved';

    public function label(): string
    {
        return __('findings.status.'.$this->value);
    }
}
