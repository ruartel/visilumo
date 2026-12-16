<?php

namespace App\Enums;

/**
 * Whether a metric could be measured. Anything other than Available must be shown as such,
 * never as zero, and is excluded from scores (neither penalized nor rewarded).
 */
enum DataAvailability: string
{
    case Available = 'available';
    /** Looked for and confirmed absent (e.g. the page has no meta description). */
    case Missing = 'missing';
    case NotApplicable = 'not_applicable';
    /** Not part of this scan (plan scope, no website, step skipped). */
    case NotCollected = 'not_collected';
    case ProviderUnavailable = 'provider_unavailable';
    /** The provider withholds it (terms, permissions, field not returned for this entity). */
    case Restricted = 'restricted';
    /** Collected earlier but past its retention or freshness window. */
    case Stale = 'stale';

    public function label(): string
    {
        return __('evidence.availability.'.$this->value);
    }

    public function hasValue(): bool
    {
        return $this === self::Available || $this === self::Missing;
    }
}
