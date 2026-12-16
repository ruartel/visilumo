<?php

namespace App\Modules\Scoring;

use App\Enums\DataAvailability as A;
use App\Enums\DataProvenance;
use App\Enums\ScoreCategory as C;
use App\Models\BusinessKeyword;
use App\Models\Scan;
use App\Models\ScanResult;
use Illuminate\Support\Collection;

/**
 * Visilumo Score v2: deterministic, no AI, documented in docs/SCORING.md.
 *
 *   overall  = Σ(category score × weight) / Σ(weight of categories that have data)
 *   coverage = Σ(weight × category coverage) / Σ(all weights)
 *
 * Missing data is excluded (neither penalized nor rewarded) and lowers coverage instead. A score with
 * coverage below scoring.min_coverage is provisional (is_partial). Not a Google ranking factor.
 */
class ScoreCalculator
{
    /** @var Collection<string, ScanResult> */
    private Collection $facts;

    public function calculate(Scan $scan): ScoreResult
    {
        $this->facts = ScanResult::query()->where('scan_id', $scan->getKey())->where('subject', 'business')->get()->keyBy('metric');
        $weights = $this->weights();

        $categories = [
            $this->search($scan),
            $this->profile(),
            $this->websiteTechnical(),
            $this->reputation(),
            $this->performance(),
            $this->consistency(),
        ];

        $weighted = 0.0;
        $availableWeight = 0;
        $coverage = 0.0;
        foreach ($categories as $category) {
            $weight = $weights[$category->category->value] ?? 0;
            $coverage += $weight * $category->coverage / 100;
            if ($category->score !== null && $weight > 0) {
                $weighted += $category->score * $weight;
                $availableWeight += $weight;
            }
        }
        $totalWeight = max(1, array_sum($weights));
        $coveragePct = (int) round(100 * $coverage / $totalWeight);

        return new ScoreResult(
            overall: $availableWeight > 0 ? (int) round($weighted / $availableWeight) : null,
            coverage: $coveragePct,
            isPartial: $coveragePct < (int) config('visilumo.scoring.min_coverage', 60),
            simulated: $this->facts->contains(fn (ScanResult $r) => $r->provenance === DataProvenance::Simulated),
            version: (string) config('visilumo.scoring.version', 'v2'),
            weights: $weights,
            categories: $categories,
        );
    }

    /** @return array<string, int> */
    public function weights(): array
    {
        $configured = (array) config('visilumo.scoring.weights', []);
        $weights = [];
        foreach (C::cases() as $category) {
            $weights[$category->value] = max(0, (int) ($configured[$category->value] ?? 0));
        }

        return $weights;
    }

    /**
     * Per keyword (weighted by priority 1→3, 2→2, 3→1): organic 1-3 = 100, 4-10 = 70, 11-20 = 40, deeper = 20,
     * not found = 0; appearing in a shown local pack counts as at least 85.
     */
    private function search(Scan $scan): CategoryScore
    {
        $queries = $scan->searchQueries()->get();
        $completed = $queries->where('status', 'completed');
        if ($completed->isEmpty()) {
            return new CategoryScore(C::Search, null, 0, ['keywords_checked' => A::NotCollected->value]);
        }

        $priorities = BusinessKeyword::query()->whereIn('id', $completed->pluck('business_keyword_id')->filter())->pluck('priority', 'id');
        $sum = 0.0;
        $weight = 0;
        foreach ($completed as $query) {
            $points = match (true) {
                $query->organic_position === null => 0,
                $query->organic_position <= 3 => 100,
                $query->organic_position <= 10 => 70,
                $query->organic_position <= 20 => 40,
                default => 20,
            };
            if ($query->local_pack_count > 0 && $query->local_pack_position !== null) {
                $points = max($points, 85);
            }
            $w = match ((int) ($priorities[$query->business_keyword_id] ?? 2)) {
                1 => 3, 3 => 1, default => 2,
            };
            $sum += $points * $w;
            $weight += $w;
        }

        return new CategoryScore(C::Search, (int) round($sum / max(1, $weight)), (int) round(100 * $completed->count() / max(1, $queries->count())), [
            'keywords_checked' => $completed->count(),
            'keywords_failed' => $queries->count() - $completed->count(),
            'top3' => $completed->filter(fn ($q) => $q->organic_position !== null && $q->organic_position <= 3)->count(),
            'top10' => $completed->filter(fn ($q) => $q->organic_position !== null && $q->organic_position <= 10)->count(),
            'local_pack' => $completed->whereNotNull('local_pack_position')->count(),
        ]);
    }

    /** Share of present fields: listing fields when a listing was read, plus the business's own profile fields. */
    private function profile(): CategoryScore
    {
        $metrics = [
            'listing.name', 'listing.address', 'listing.phone', 'listing.website', 'listing.category', 'listing.opening_hours',
            'profile.business.phone', 'profile.business.website', 'profile.business.address', 'profile.business.category',
            'profile.business.description', 'profile.business.services',
        ];

        return $this->presence(C::ProfileCompleteness, $metrics);
    }

    /** Technical 50%, on-page 30%, conversion 20% of the native website audit (renormalized over available parts). */
    private function websiteTechnical(): CategoryScore
    {
        return $this->blend(C::WebsiteTechnical, ['website.technical_score' => 50, 'website.onpage_score' => 30, 'website.conversion_score' => 20]);
    }

    /**
     * rating part = (rating − 3) / 2, clamped 0..1 (3.0★ → 0, 5.0★ → 100); volume part = log10(reviews + 1) / log10(101), max 1.
     * score = 70% rating + 30% volume. Zero reviews (a verified fact) scores 0.
     */
    private function reputation(): CategoryScore
    {
        $count = $this->numeric('reputation.review_count');
        $rating = $this->numeric('reputation.rating');
        $inputs = ['review_count' => $count ?? $this->availability('reputation.review_count'), 'rating' => $rating ?? $this->availability('reputation.rating')];

        if ($count === null) {
            return new CategoryScore(C::Reputation, null, 0, $inputs);
        }
        if ($count == 0) {
            return new CategoryScore(C::Reputation, 0, 100, $inputs);
        }
        $volume = min(1, log10($count + 1) / log10(101));
        if ($rating === null) {
            return new CategoryScore(C::Reputation, (int) round(100 * $volume), 50, $inputs);
        }
        $ratingPart = max(0, min(1, ($rating - 3) / 2));

        return new CategoryScore(C::Reputation, (int) round(100 * (0.7 * $ratingPart + 0.3 * $volume)), 100, $inputs);
    }

    /** Mobile lab score 60%, desktop lab score 25%, mobile field-data category 15% (FAST 100, AVERAGE 60, SLOW 20). */
    private function performance(): CategoryScore
    {
        $field = $this->facts->get('performance.mobile.field_category');
        $fieldScore = $field?->availability === A::Available ? match ($field->value) {
            'FAST' => 100, 'AVERAGE' => 60, 'SLOW' => 20, default => null,
        } : null;

        return $this->blend(C::WebsitePerformance, ['performance.mobile.score' => 60, 'performance.desktop.score' => 25], ['performance.mobile.field_category' => [15, $fieldScore]]);
    }

    /** Matching phone, website and name between the business record and its listing: share of matches. */
    private function consistency(): CategoryScore
    {
        $metrics = ['consistency.phone', 'consistency.website', 'consistency.name'];
        $available = array_filter($metrics, fn ($m) => $this->facts->get($m)?->availability === A::Available);
        $inputs = [];
        foreach ($metrics as $m) {
            $inputs[$m] = in_array($m, $available, true) ? $this->facts->get($m)->value : $this->availability($m);
        }
        if ($available === []) {
            return new CategoryScore(C::InfoConsistency, null, 0, $inputs);
        }
        $matches = count(array_filter($available, fn ($m) => $this->facts->get($m)->value === true));

        return new CategoryScore(C::InfoConsistency, (int) round(100 * $matches / count($available)), (int) round(100 * count($available) / count($metrics)), $inputs);
    }

    /** @param list<string> $metrics */
    private function presence(C $category, array $metrics): CategoryScore
    {
        $inputs = [];
        $present = 0;
        $evaluated = 0;
        foreach ($metrics as $metric) {
            $fact = $this->facts->get($metric);
            $state = $fact?->availability;
            if ($state === A::Available || $state === A::Missing) {
                $has = $state === A::Available && $fact->value !== false && $fact->value !== null && $fact->value !== '';
                $present += $has ? 1 : 0;
                $evaluated++;
                $inputs[$metric] = $has;
            } else {
                $inputs[$metric] = $state?->value ?? A::NotCollected->value;
            }
        }

        return new CategoryScore($category, $evaluated > 0 ? (int) round(100 * $present / $evaluated) : null, (int) round(100 * $evaluated / count($metrics)), $inputs);
    }

    /**
     * @param  array<string, int>  $parts  metric => weight (numeric 0-100 metrics)
     * @param  array<string, array{0: int, 1: int|null}>  $extra  metric => [weight, precomputed score]
     */
    private function blend(C $category, array $parts, array $extra = []): CategoryScore
    {
        $sum = 0.0;
        $weight = 0;
        $total = array_sum($parts) + array_sum(array_map(fn ($e) => $e[0], $extra));
        $inputs = [];
        foreach ($parts as $metric => $w) {
            $value = $this->numeric($metric);
            $inputs[$metric] = $value ?? $this->availability($metric);
            if ($value !== null) {
                $sum += $value * $w;
                $weight += $w;
            }
        }
        foreach ($extra as $metric => [$w, $value]) {
            $inputs[$metric] = $value ?? $this->availability($metric);
            if ($value !== null) {
                $sum += $value * $w;
                $weight += $w;
            }
        }

        return new CategoryScore($category, $weight > 0 ? (int) round($sum / $weight) : null, (int) round(100 * $weight / max(1, $total)), $inputs);
    }

    private function numeric(string $metric): ?float
    {
        $fact = $this->facts->get($metric);

        return $fact?->availability === A::Available && is_numeric($fact->value) ? (float) $fact->value : null;
    }

    private function availability(string $metric): string
    {
        return $this->facts->get($metric)?->availability->value ?? A::NotCollected->value;
    }
}
