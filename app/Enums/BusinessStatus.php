<?php

namespace App\Enums;

enum BusinessStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Archived = 'archived';

    public function label(): string
    {
        return __('businesses.status.'.$this->value);
    }
}
