<?php

namespace App\Enums;

/**
 * What a scan collects. The step list of each type is configured in config/visilumo.php
 * (scans.profiles) so scope can change without code changes. AI visibility is Phase 3.
 */
enum ScanType: string
{
    /** First scan after onboarding: everything the plan allows. */
    case Initial = 'initial';
    /** Lead-magnet scan for free plans: homepage only, few keywords, no competitor metrics. */
    case Free = 'free';
    case Full = 'full';
    /** Started by the scheduler according to the business scan frequency. */
    case Scheduled = 'scheduled';
    /** Started by the user from the dashboard. */
    case Manual = 'manual';
    case Competitor = 'competitor';
    case WebsiteOnly = 'website_only';

    public function feature(): Feature
    {
        return match ($this) {
            self::WebsiteOnly => Feature::MonthlyWebsiteAudits,
            default => Feature::MonthlyScans,
        };
    }

    public function label(): string
    {
        return __('scans.types.'.$this->value);
    }

    /** @return list<self> Types a customer may start from the dashboard. */
    public static function userStartable(): array
    {
        return [self::Manual, self::WebsiteOnly, self::Competitor];
    }
}
