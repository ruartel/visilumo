<?php

namespace App\Modules\Recommendations;

use App\Enums\FindingSeverity;
use App\Enums\Level;
use App\Enums\RecommendationPriority;

/**
 * Deterministic prioritization. AI may suggest impact, effort and confidence, but the final priority is
 * always computed here from validated inputs, and only a linked critical rule-based finding can make a
 * recommendation critical (an AI suggestion of "critical" is ignored).
 *
 * score = impact×10 + linked finding severity×8 (critical 4 … low 1, none 0) + (4 − effort)×4
 *         + confidence×2 + 6 when it serves one of the owner's goals
 * priority = critical if a linked finding is critical; else high ≥ 60, medium ≥ 40, low below.
 */
class RecommendationPrioritizer
{
    public const HIGH_THRESHOLD = 60;

    public const MEDIUM_THRESHOLD = 40;

    /** @return array{0: RecommendationPriority, 1: int} */
    public function prioritize(Level $impact, Level $effort, Level $confidence, ?FindingSeverity $linkedSeverity, bool $servesGoal): array
    {
        $severity = match ($linkedSeverity) {
            FindingSeverity::Critical => 4,
            FindingSeverity::High => 3,
            FindingSeverity::Medium => 2,
            FindingSeverity::Low => 1,
            default => 0,
        };

        $score = $impact->weight() * 10 + $severity * 8 + (4 - $effort->weight()) * 4 + $confidence->weight() * 2 + ($servesGoal ? 6 : 0);

        $priority = match (true) {
            $linkedSeverity === FindingSeverity::Critical => RecommendationPriority::Critical,
            $score >= self::HIGH_THRESHOLD => RecommendationPriority::High,
            $score >= self::MEDIUM_THRESHOLD => RecommendationPriority::Medium,
            default => RecommendationPriority::Low,
        };

        return [$priority, $score];
    }
}
