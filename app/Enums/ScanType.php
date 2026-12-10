<?php

namespace App\Enums;

enum ScanType: string
{
    case SearchVisibility = 'search_visibility';
    case AiVisibility = 'ai_visibility';
    case WebsiteAudit = 'website_audit';
    case Reputation = 'reputation';
    case Competitors = 'competitors';
    case FullAudit = 'full_audit';

    public function feature(): Feature
    {
        return match ($this) {
            self::AiVisibility => Feature::MonthlyAiVisibilityChecks,
            self::WebsiteAudit => Feature::MonthlyWebsiteAudits,
            default => Feature::MonthlyScans,
        };
    }
}
