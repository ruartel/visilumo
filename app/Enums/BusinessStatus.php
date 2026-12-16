<?php

namespace App\Enums;

enum BusinessStatus: string
{
    case Onboarding = 'onboarding';
    case Active = 'active';
    case Paused = 'paused';
    case Archived = 'archived';

    public function label(): string
    {
        return __('businesses.status.'.$this->value);
    }

    /** Statuses a user can pick in the edit form. */
    public static function editable(): array
    {
        return [self::Active, self::Paused, self::Archived];
    }
}
