<?php

namespace App\Enums;

/** Business goals the owner can choose. */
enum BusinessGoalType: string
{
    case PhoneInquiries = 'phone_inquiries';
    case WebsiteTraffic = 'website_traffic';
    case LocalVisibility = 'local_visibility';
    case AiVisibility = 'ai_visibility';
    case Reputation = 'reputation';
    case Appointments = 'appointments';
    case NewCities = 'new_cities';
    case Conversion = 'conversion';

    public function label(): string
    {
        return __('ai.enums.business_goal_type.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
