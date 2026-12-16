<?php

namespace App\Modules\Competitors;

use App\Modules\Discovery\Support\Normalizer;

/**
 * Explainable competitor relevance (0-100). Each factor contributes only when it can be evaluated; the score
 * is the share of points earned over the factors that were available, so unknown data is neither a penalty
 * nor a bonus. The breakdown is stored and shown to the user.
 */
class RelevanceScorer
{
    public const WEIGHTS = ['category' => 30, 'service' => 20, 'geo' => 25, 'keywords' => 25];

    /**
     * @param  array{business_category: string|null, candidate_categories: list<string>, business_services: list<string>, service_keyword_hits: int|null, service_keywords: int, distance_km: float|null, same_area: bool|null, keyword_appearances: int|null, keywords_checked: int}  $f
     * @return array{score: int|null, factors: array<string, array{points: int|null, max: int, detail: mixed}>}
     */
    public function score(array $f): array
    {
        $factors = [
            'category' => $this->category($f['business_category'], $f['candidate_categories']),
            'service' => $f['service_keywords'] > 0 && $f['service_keyword_hits'] !== null
                ? ['points' => (int) round(self::WEIGHTS['service'] * min(1, $f['service_keyword_hits'] / $f['service_keywords'])), 'detail' => $f['service_keyword_hits'].'/'.$f['service_keywords']]
                : ['points' => null, 'detail' => null],
            'geo' => $this->geo($f['distance_km'], $f['same_area']),
            'keywords' => $f['keywords_checked'] > 0 && $f['keyword_appearances'] !== null
                ? ['points' => (int) round(self::WEIGHTS['keywords'] * min(1, $f['keyword_appearances'] / $f['keywords_checked'])), 'detail' => $f['keyword_appearances'].'/'.$f['keywords_checked']]
                : ['points' => null, 'detail' => null],
        ];

        $earned = 0;
        $possible = 0;
        $out = [];
        foreach ($factors as $key => $factor) {
            $out[$key] = ['points' => $factor['points'], 'max' => self::WEIGHTS[$key], 'detail' => $factor['detail']];
            if ($factor['points'] !== null) {
                $earned += $factor['points'];
                $possible += self::WEIGHTS[$key];
            }
        }

        // At least two factors must be known for a meaningful score.
        $known = count(array_filter($factors, fn ($f) => $f['points'] !== null));

        return ['score' => $known >= 2 && $possible > 0 ? (int) round(100 * $earned / $possible) : null, 'factors' => $out];
    }

    /**
     * @param  list<string>  $candidate
     * @return array{points: int|null, detail: mixed}
     */
    private function category(?string $business, array $candidate): array
    {
        if (! $business || $candidate === []) {
            return ['points' => null, 'detail' => null];
        }
        $b = Normalizer::keyword($business);
        $best = 0.0;
        foreach ($candidate as $category) {
            $c = Normalizer::keyword(str_replace('_', ' ', $category));
            $similarity = ($c === $b || str_contains($c, $b) || str_contains($b, $c)) ? 1.0 : Normalizer::nameSimilarity($c, $b);
            $best = max($best, $similarity);
        }

        return ['points' => (int) round(self::WEIGHTS['category'] * ($best >= 0.8 ? 1 : ($best >= 0.5 ? 0.5 : 0))), 'detail' => round($best, 2)];
    }

    /** @return array{points: int|null, detail: mixed} */
    private function geo(?float $distance, ?bool $sameArea): array
    {
        if ($distance !== null) {
            $share = match (true) {
                $distance <= 2 => 1.0, $distance <= 5 => 0.8, $distance <= 10 => 0.6, $distance <= 25 => 0.3, default => 0.0,
            };

            return ['points' => (int) round(self::WEIGHTS['geo'] * $share), 'detail' => $distance.' km'];
        }
        if ($sameArea !== null) {
            return ['points' => $sameArea ? (int) round(self::WEIGHTS['geo'] * 0.7) : 0, 'detail' => $sameArea ? 'same_area' : 'other_area'];
        }

        return ['points' => null, 'detail' => null];
    }
}
