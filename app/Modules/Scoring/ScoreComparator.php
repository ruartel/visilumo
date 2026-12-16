<?php

namespace App\Modules\Scoring;

use App\Models\BusinessScore;

/**
 * Score history is compared only when it is meaningful: same scoring version, both scores at or above the
 * minimum coverage, and coverage within scoring.max_coverage_gap points of each other.
 */
class ScoreComparator
{
    /** @return array{comparable: bool, reason: string|null, delta: int|null, categories: array<string, int|null>} */
    public function compare(BusinessScore $current, ?BusinessScore $previous): array
    {
        $none = ['comparable' => false, 'delta' => null, 'categories' => []];
        if (! $previous) {
            return $none + ['reason' => 'no_previous'];
        }
        if ($previous->version !== $current->version) {
            return $none + ['reason' => 'version_changed'];
        }
        $min = (int) config('visilumo.scoring.min_coverage', 60);
        if ($current->is_partial || $previous->is_partial || $current->coverage < $min || $previous->coverage < $min) {
            return $none + ['reason' => 'low_coverage'];
        }
        if (abs($current->coverage - $previous->coverage) > (int) config('visilumo.scoring.max_coverage_gap', 15)) {
            return $none + ['reason' => 'coverage_changed'];
        }
        if ($current->overall === null || $previous->overall === null) {
            return $none + ['reason' => 'no_score'];
        }

        $before = $previous->breakdowns->keyBy(fn ($b) => $b->category->value);
        $categories = [];
        foreach ($current->breakdowns as $breakdown) {
            $old = $before->get($breakdown->category->value);
            $categories[$breakdown->category->value] = $breakdown->score !== null && $old?->score !== null ? $breakdown->score - $old->score : null;
        }

        return ['comparable' => true, 'reason' => null, 'delta' => $current->overall - $previous->overall, 'categories' => $categories];
    }
}
