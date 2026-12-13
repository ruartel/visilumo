<?php

namespace App\Enums;

/** Selecting a listing in discovery never verifies ownership; verification is a separate flow. */
enum OwnershipStatus: string
{
    case Unverified = 'unverified';
    case Pending = 'pending';
    case Verified = 'verified';

    public function label(): string
    {
        return __('onboarding.ownership.'.$this->value);
    }
}
