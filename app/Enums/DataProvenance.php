<?php

namespace App\Enums;

/**
 * Every data point shown to a customer must declare where it came from.
 * AI-generated reports must keep these categories visibly separate.
 */
enum DataProvenance: string
{
    /** Returned by an external provider and traceable to a source. */
    case Verified = 'verified';
    /** Derived or modelled; not directly observed. */
    case Estimated = 'estimated';
    /** Could not be obtained; must never be filled with invented values. */
    case Missing = 'missing';
    /** Advice produced by Visibora or an AI model. */
    case Recommendation = 'recommendation';
    /** Synthetic data produced by a fake provider (local/dev/test only). */
    case Simulated = 'simulated';
}
