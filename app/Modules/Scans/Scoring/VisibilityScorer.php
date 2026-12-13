<?php

namespace App\Modules\Scans\Scoring;

use App\Enums\DataProvenance;
use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Models\Business;
use App\Models\Scan;

/**
 * Digital visibility score, model v1 (documented in docs/PHASE_2.md §6).
 *
 * Components with no data are excluded and reported as "missing"; the score is the weighted
 * average of available components and `coverage` is the share of the model that had data.
 * Every component lists the factors behind it so the UI can explain the number.
 */
class VisibilityScorer
{
    public const VERSION = 'v1';

    public const WEIGHTS = ['search' => 35, 'website' => 25, 'listing' => 25, 'completeness' => 15];

    public function score(Scan $scan, Business $business): ScoreResult
    {
        $steps = $scan->steps()->get()->keyBy(fn ($s) => $s->step->value);
        $simulated = false;

        $components = [
            'search' => $this->search($scan, $steps->get(ScanStepKey::SearchVisibility->value), $simulated),
            'website' => $this->website($scan, $business, $simulated),
            'listing' => $this->listing($steps->get(ScanStepKey::BusinessProfile->value), $simulated),
            'completeness' => $this->completeness($business),
        ];

        $weighted = 0;
        $coverage = 0;
        foreach ($components as $key => &$component) {
            $component['weight'] = self::WEIGHTS[$key];
            if ($component['value'] !== null) {
                $weighted += $component['value'] * self::WEIGHTS[$key];
                $coverage += self::WEIGHTS[$key];
            }
        }
        unset($component);

        // Completeness alone is not a visibility measurement.
        $score = $coverage > self::WEIGHTS['completeness'] ? (int) round($weighted / $coverage) : null;

        return new ScoreResult($score, $coverage, $components, $simulated, self::VERSION);
    }

    /** Points for one keyword position (NULL = not found). */
    public static function positionPoints(?int $position): int
    {
        return match (true) {
            $position === null => 0,
            $position <= 3 => 100,
            $position <= 10 => 70,
            $position <= 20 => 40,
            default => 0,
        };
    }

    private function search(Scan $scan, $step, bool &$simulated): array
    {
        $results = $scan->keywordResults()->get();
        if (! $step || $step->status !== ScanStepStatus::Completed || $results->isEmpty()) {
            return $this->missing($step?->reason ?? 'not_checked');
        }

        $simulated = $simulated || $results->contains(fn ($r) => $r->provenance === DataProvenance::Simulated);
        $points = $results->map(fn ($r) => self::positionPoints($r->position));

        return [
            'value' => (int) round($points->avg()),
            'status' => 'measured',
            'factors' => [
                'checked' => $results->count(),
                'top3' => $results->filter(fn ($r) => $r->position !== null && $r->position <= 3)->count(),
                'top10' => $results->filter(fn ($r) => $r->position !== null && $r->position <= 10)->count(),
                'top20' => $results->filter(fn ($r) => $r->position !== null && $r->position <= 20)->count(),
                'not_found' => $results->whereNull('position')->count(),
            ],
        ];
    }

    private function website(Scan $scan, Business $business, bool &$simulated): array
    {
        if (! $business->website_url) {
            // The user told us there is no website: a real, verified absence, not missing data.
            return ['value' => 0, 'status' => 'measured', 'factors' => ['no_website' => true]];
        }

        $audit = $scan->websiteAudit()->first();
        $scores = $audit ? array_filter($audit->categoryScores(), fn ($v) => $v !== null) : [];
        if (! $scores) {
            return $this->missing('not_audited');
        }

        $simulated = $simulated || $audit->provenance === DataProvenance::Simulated;

        return ['value' => (int) round(array_sum($scores) / count($scores)), 'status' => 'measured', 'factors' => $scores];
    }

    private function listing($step, bool &$simulated): array
    {
        $summary = $step?->summary ?? [];
        if (! $step || $step->status !== ScanStepStatus::Completed || ! ($summary['found'] ?? false)) {
            return $this->missing($step?->reason ?? (($summary['found'] ?? null) === false ? 'listing_not_found' : 'no_listing'));
        }

        $simulated = $simulated || ($summary['provenance'] ?? null) === DataProvenance::Simulated->value;
        $rating = $summary['rating'] ?? null;
        $reviews = $summary['review_count'] ?? null;

        $parts = [];
        if ($rating !== null) {
            $parts['rating'] = [(float) $rating / 5 * 60, 60];
        }
        if ($reviews !== null) {
            $parts['reviews'] = [min((int) $reviews, 50) / 50 * 40, 40];
        }
        if (! $parts) {
            return $this->missing('no_rating_data');
        }

        $earned = array_sum(array_column($parts, 0));
        $max = array_sum(array_column($parts, 1));

        return [
            'value' => (int) round(100 * $earned / $max),
            'status' => 'measured',
            'factors' => ['rating' => $rating, 'review_count' => $reviews],
        ];
    }

    private function completeness(Business $business): array
    {
        $location = $business->primaryLocation()->first();
        $checks = [
            'website' => filled($business->website_url),
            'phone' => filled($business->phone),
            'address_or_service_areas' => filled($location?->address_line) || ! empty($business->service_areas),
            'category' => filled($business->category),
            'services' => ! empty($business->services),
            'social_links' => ! empty($business->social_links),
            'listing_linked' => filled($business->identity_provider_id),
            'keywords' => $business->keywords()->count() >= 3,
        ];

        return [
            'value' => (int) round(100 * count(array_filter($checks)) / count($checks)),
            'status' => 'measured',
            'factors' => $checks,
        ];
    }

    private function missing(string $reason): array
    {
        return ['value' => null, 'status' => 'missing', 'factors' => ['reason' => $reason]];
    }
}
