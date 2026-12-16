<?php

namespace App\Modules\WebsiteAudit;

use App\Enums\FindingSeverity;
use App\Modules\Integrations\Data\AuditCheckResult;

/**
 * Section scores 0-100 = weighted share of points over evaluable checks (pass 1, warn 0.5, fail 0).
 * Weights by severity. Checks that are not applicable or not collected are excluded; a section without
 * evaluable checks scores NULL (unknown), never 0.
 */
class WebsiteAuditScorer
{
    private const WEIGHTS = ['critical' => 5, 'high' => 3, 'medium' => 2, 'low' => 1, 'info' => 0];

    /**
     * @param  list<AuditCheckResult>  $checks
     * @return array{technical: int|null, onpage: int|null, conversion: int|null}
     */
    public function scores(array $checks): array
    {
        $scores = [];
        foreach (['technical', 'onpage', 'conversion'] as $category) {
            $earned = 0.0;
            $possible = 0;
            foreach ($checks as $check) {
                $points = $check->status->points();
                if ($check->category !== $category || $points === null) {
                    continue;
                }
                $weight = self::WEIGHTS[$check->severity->value];
                $earned += $points * $weight;
                $possible += $weight;
            }
            $scores[$category] = $possible > 0 ? (int) round(100 * $earned / $possible) : null;
        }

        return $scores;
    }

    public static function weight(FindingSeverity $severity): int
    {
        return self::WEIGHTS[$severity->value];
    }
}
