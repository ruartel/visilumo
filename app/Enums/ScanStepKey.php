<?php

namespace App\Enums;

/** Ordered steps of a scan. The order of cases is the execution order. */
enum ScanStepKey: string
{
    case BusinessProfile = 'business_profile';
    case SearchVisibility = 'search_visibility';
    case WebsiteAudit = 'website_audit';
    case CompetitorDiscovery = 'competitor_discovery';
    case Scoring = 'scoring';

    public function label(): string
    {
        return __('scans.steps.'.$this->value);
    }

    /** @return list<self> */
    public static function forType(ScanType $type): array
    {
        return match ($type) {
            ScanType::FullAudit => self::cases(),
            ScanType::SearchVisibility => [self::SearchVisibility, self::Scoring],
            ScanType::WebsiteAudit => [self::WebsiteAudit, self::Scoring],
            ScanType::Reputation => [self::BusinessProfile, self::Scoring],
            ScanType::Competitors => [self::CompetitorDiscovery],
            ScanType::AiVisibility => [],
        };
    }
}
