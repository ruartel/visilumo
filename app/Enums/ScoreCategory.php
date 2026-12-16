<?php

namespace App\Enums;

/** Categories of the Visilumo Score. Weights are configured in config/visilumo.php (scoring.weights). */
enum ScoreCategory: string
{
    case Search = 'search';
    case ProfileCompleteness = 'profile_completeness';
    case WebsiteTechnical = 'website_technical';
    case Reputation = 'reputation';
    case WebsitePerformance = 'website_performance';
    case InfoConsistency = 'info_consistency';

    public function label(): string
    {
        return __('scoring.categories.'.$this->value);
    }
}
