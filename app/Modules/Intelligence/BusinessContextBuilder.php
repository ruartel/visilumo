<?php

namespace App\Modules\Intelligence;

use App\Enums\CompetitorStatus;
use App\Enums\DataAvailability;
use App\Enums\FindingStatus;
use App\Enums\RecommendationStatus;
use App\Enums\TaskStatus;
use App\Http\Controllers\Businesses\BusinessInsightsController;
use App\Models\Business;
use App\Models\BusinessScore;
use App\Models\CompetitorSnapshot;
use App\Models\GeoScore;
use App\Models\Recommendation;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\ScanResult;
use App\Models\Task;
use App\Modules\Intelligence\Data\BusinessContext;
use Illuminate\Support\Facades\App;

/**
 * Builds the compact evidence pack about one business from Phase 2 data (and Phase 3 goals, GEO, tasks).
 *
 * - Every observation has an evidence id, source, collection date, value and availability.
 * - Only this business's rows are read, always with an explicit organization_id constraint
 *   (works in jobs without a tenant context and can never mix tenants).
 * - No raw HTML or provider responses; review texts are trimmed and stripped of names, e-mails, phones
 *   and links; the business phone and e-mail are not sent (only whether they exist).
 * - Size is capped (visilumo.ai.context.*); less important sections are trimmed first.
 */
class BusinessContextBuilder
{
    /** Metrics that are long, raw or not useful to a model. */
    private const SKIP_METRICS = ['reputation.review_sample', 'search.query'];

    public function __construct(private readonly EvidenceLabeler $labels) {}

    public function build(Business $business, ?Scan $scan = null, ?string $locale = null, ?int $maxChars = null): BusinessContext
    {
        $locale ??= $business->locale ?: 'he';
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            return $this->assemble($business, $scan ?? BusinessInsightsController::latestScan($business), $maxChars ?? (int) config('visilumo.ai.context.max_chars', 24_000));
        } finally {
            App::setLocale($previous);
        }
    }

    private function assemble(Business $business, ?Scan $scan, int $maxChars): BusinessContext
    {
        $cfg = (array) config('visilumo.ai.context');
        $orgId = (int) $business->organization_id;
        $evidence = [];
        $text = fn (?string $v, ?int $max = null) => $v === null ? null : mb_substr(trim(strip_tags($v)), 0, $max ?? (int) ($cfg['max_text'] ?? 300));

        $location = $business->primaryLocation()->withoutGlobalScopes()->where('organization_id', $orgId)->first();
        $data = [
            'business' => array_filter([
                'name' => $business->name,
                'alternative_names' => array_slice((array) $business->alternative_names, 0, 5),
                'category' => $business->category,
                'description' => $text($business->description),
                'services' => array_slice(array_map(fn ($s) => $text((string) $s, 80), (array) $business->services), 0, 10),
                'service_areas' => array_slice(array_map(fn ($s) => $text((string) $s, 60), (array) $business->service_areas), 0, 10),
                'city' => $location?->city,
                'has_physical_location' => (bool) $business->has_physical_location,
                'website_domain' => $business->domain(),
                'has_phone' => (bool) $business->phone,
                'preferred_language' => $business->locale,
            ], fn ($v) => $v !== null && $v !== []),
        ];
        foreach (['category', 'description', 'services', 'city', 'website_domain'] as $field) {
            if (isset($data['business'][$field])) {
                $evidence['b.'.$field] = $this->meta('business', __('ai.context.business_field.'.$field), $data['business'][$field], 'available', $business->updated_at?->toIso8601String());
            }
        }

        // Goals and preferences (owner-provided).
        $goals = $business->goals()->withoutGlobalScopes()->where('organization_id', $orgId)->orderBy('priority')->get();
        $data['goals'] = $goals->map(function ($g) use (&$evidence) {
            $id = 'goal.'.$g->goal->value;
            $evidence[$id] = $this->meta('goal', $g->goal->label(), $g->goal->value, 'available', $g->updated_at?->toIso8601String());

            return ['id' => $id, 'goal' => $g->goal->value, 'priority' => $g->priority];
        })->values()->all();
        $prefs = $business->preference()->withoutGlobalScopes()->where('organization_id', $orgId)->first();
        if ($prefs) {
            $data['preferences'] = array_filter([
                'budget_range' => $prefs->budget_range,
                'weekly_time' => $prefs->weekly_time,
                'tech_level' => $prefs->tech_level,
                'channels' => $prefs->channels,
                'target_audience' => $text($prefs->target_audience, 200),
                'main_services' => array_slice((array) $prefs->main_services, 0, 10),
                'growth_areas' => array_slice((array) $prefs->growth_areas, 0, 10),
            ], fn ($v) => $v !== null && $v !== []);
        }

        $coverage = 0;
        if ($scan && (int) $scan->organization_id === $orgId && (int) $scan->business_id === (int) $business->getKey()) {
            $data['scan'] = [
                'type' => $scan->type->value,
                'status' => $scan->status->value,
                'finished_at' => $scan->finished_at?->toIso8601String(),
                'coverage' => $scan->coverage,
            ];
            $coverage = (int) $scan->coverage;

            $score = BusinessScore::withoutGlobalScopes()->where('organization_id', $orgId)->where('scan_id', $scan->getKey())->with('breakdowns')->first();
            if ($score) {
                $data['score'] = [
                    'id' => 'score.overall',
                    'overall' => $score->overall,
                    'coverage' => $score->coverage,
                    'provisional' => (bool) $score->is_partial,
                    'categories' => $score->breakdowns->map(fn ($b) => ['category' => $b->category, 'score' => $b->score, 'coverage' => $b->coverage])->values()->all(),
                    'note' => 'Deterministic Visilumo score; explain it, never change it.',
                ];
                $evidence['score.overall'] = $this->meta('business_score', __('ai.context.score'), $score->overall, $score->overall === null ? 'missing' : 'available', $score->computed_at?->toIso8601String());
            }
            $history = BusinessScore::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
                ->whereNotNull('overall')->latest('computed_at')->limit((int) ($cfg['score_history'] ?? 5))->get(['overall', 'computed_at']);
            if ($history->count() > 1) {
                $data['score_history'] = $history->map(fn ($h) => ['date' => $h->computed_at?->toDateString(), 'overall' => $h->overall])->reverse()->values()->all();
            }

            // Evidence (business subject only), excluding raw/long metrics.
            $results = ScanResult::withoutGlobalScopes()->where('organization_id', $orgId)->where('scan_id', $scan->getKey())->where('subject', 'business')
                ->whereNotIn('metric', self::SKIP_METRICS)->orderBy('category')->orderBy('metric')->get();
            $items = [];
            $missing = [];
            foreach ($results as $r) {
                $id = 'm.'.strtolower($r->metric);
                if (! preg_match('/^[a-z0-9_.\-]{1,110}$/', $r->metric)) {
                    continue;
                }
                $value = $this->compactValue($r->value);
                $availability = $r->availability?->value;
                $label = $this->labels->metric($r->metric);
                $evidence[$id] = $this->meta('scan_result', $label, $value, $availability, $r->collected_at?->toIso8601String(), scanResultId: $r->getKey());
                if ($r->availability === DataAvailability::Available) {
                    $items[] = ['id' => $id, 'category' => $r->category, 'metric' => $r->metric, 'label' => $label, 'value' => $value, 'collected_at' => $r->collected_at?->toDateString(), 'provenance' => $r->provenance?->value];
                } else {
                    $missing[] = $label.' ('.__('evidence.availability.'.$availability).')';
                }
            }
            $data['evidence'] = array_slice($items, 0, (int) ($cfg['max_evidence'] ?? 60));
            $data['missing'] = array_slice(array_values(array_unique($missing)), 0, 15);

            // Rule-based findings (open ones).
            $findings = ScanFinding::withoutGlobalScopes()->where('organization_id', $orgId)->where('scan_id', $scan->getKey())
                ->where('status', '!=', FindingStatus::Dismissed->value)->get();
            $data['findings'] = $findings->take((int) ($cfg['max_findings'] ?? 30))->map(function (ScanFinding $f) use (&$evidence) {
                $id = 'f.'.$f->rule;
                $evidence[$id] = $this->meta('scan_finding', $f->title(), $f->severity->value, 'available', $f->created_at?->toIso8601String(), scanFindingId: $f->getKey());
                $metrics = array_values(array_filter(array_map(
                    fn ($e) => 'm.'.strtolower((string) (is_array($e) ? ($e['metric'] ?? '') : $e)),
                    (array) ($f->evidence ?? []),
                ), fn ($m) => isset($evidence[$m])));

                return [
                    'id' => $id, 'rule' => $f->rule, 'category' => $f->category, 'severity' => $f->severity->value,
                    'effort' => $f->effort->value, 'title' => $f->title(), 'action' => mb_substr($f->action(), 0, 300), 'evidence' => $metrics,
                ];
            })->values()->all();

            // Comparable own metrics (for competitor comparison).
            $val = fn (string $m) => ($e = $evidence['m.'.$m] ?? null) && $e['availability'] === 'available' ? $e['value'] : null;
            $data['business_metrics'] = array_filter([
                'rating' => $val('reputation.rating'),
                'review_count' => $val('reputation.review_count'),
                'search_appearances' => $val('search.organic_found'),
                'keywords_checked' => $val('search.keywords_checked'),
                'performance_score' => $val('performance.mobile.score'),
            ], fn ($v) => $v !== null);

            // Confirmed competitors with this scan's snapshot.
            $snapshots = CompetitorSnapshot::withoutGlobalScopes()->where('organization_id', $orgId)->where('scan_id', $scan->getKey())->get()->keyBy('competitor_id');
            $competitors = $business->competitors()->withoutGlobalScopes()->where('organization_id', $orgId)
                ->where('status', CompetitorStatus::Active->value)->orderByDesc('relevance_score')->limit((int) ($cfg['max_competitors'] ?? 5))->get();
            $data['competitors'] = $competitors->map(function ($c) use ($snapshots, &$evidence) {
                $s = $snapshots->get($c->getKey());
                $id = 'c.'.$c->getKey();
                $evidence[$id] = $this->meta('competitor', $c->name, $c->domain, 'available', $c->confirmed_at?->toIso8601String());
                $row = ['id' => $id, 'name' => $c->name, 'domain' => $c->domain, 'evidence' => []];
                foreach (['rating', 'review_count', 'search_appearances', 'keywords_checked', 'performance_score', 'audit_score', 'completeness'] as $metric) {
                    $value = $s?->{$metric};
                    $row[$metric] = $value;
                    if ($value !== null) {
                        $evidence[$id.'.'.$metric] = $this->meta('competitor_snapshot', $c->name.': '.__('ai.context.competitor_metric.'.$metric), $value, 'available', $s?->collected_at?->toIso8601String());
                        $row['evidence'][] = $id.'.'.$metric;
                    }
                }

                return $row;
            })->values()->all();

            // Review sample (not the full history). No author names, contacts or links.
            $sample = ScanResult::withoutGlobalScopes()->where('organization_id', $orgId)->where('scan_id', $scan->getKey())
                ->where('subject', 'business')->where('metric', 'reputation.review_sample')->first();
            $reviews = $sample && $sample->availability === DataAvailability::Available ? array_values((array) $sample->value) : [];
            if ($reviews !== []) {
                $items = [];
                foreach (array_slice($reviews, 0, (int) ($cfg['max_reviews'] ?? 10)) as $i => $review) {
                    $id = 'r.'.($i + 1);
                    $clean = $this->scrubPersonal((string) ($review['text'] ?? ''));
                    $items[] = ['id' => $id, 'rating' => (int) ($review['rating'] ?? 0), 'text' => mb_substr($clean, 0, 400)];
                    $evidence[$id] = $this->meta('review', __('ai.context.review', ['n' => $i + 1]), ['rating' => (int) ($review['rating'] ?? 0), 'text' => mb_substr($clean, 0, 200)], 'available', $sample->collected_at?->toIso8601String());
                }
                $data['reviews'] = [
                    'sample_size' => count($items),
                    'total_count' => $val('reputation.review_count'),
                    'collected_at' => $sample->collected_at?->toDateString(),
                    'note' => 'Small sample returned by the listing provider; not the complete review history.',
                    'items' => $items,
                ];
            }
        } else {
            $data['missing'] = [__('ai.context.no_scan')];
        }

        // Latest GEO score.
        $geo = GeoScore::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())->latest('computed_at')->first();
        if ($geo) {
            $data['geo'] = [
                'id' => 'g.score', 'status' => $geo->status, 'mention_rate' => $geo->mention_rate, 'recommendation_rate' => $geo->recommendation_rate,
                'competitor_mention_rate' => $geo->competitor_mention_rate, 'citation_rate' => $geo->citation_rate,
                'valid_observations' => $geo->valid_observations, 'computed_at' => $geo->computed_at?->toDateString(),
                'note' => 'Share of sampled AI-assistant answers (API, controlled questions) that mention the business; not real-world reach.',
            ];
            $evidence['g.score'] = $this->meta('geo_score', __('ai.context.geo'), $geo->mention_rate, $geo->status === 'ok' ? 'available' : 'missing', $geo->computed_at?->toIso8601String());
        }

        // Existing recommendations and completed tasks (avoid repeating advice).
        $data['existing_recommendations'] = Recommendation::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
            ->whereIn('status', [RecommendationStatus::New->value, RecommendationStatus::Recurring->value, RecommendationStatus::Dismissed->value])
            ->orderByDesc('priority_score')->limit(15)->get(['title', 'status', 'category'])
            ->map(fn ($r) => ['title' => $r->title, 'status' => $r->status->value, 'category' => $r->category->value])->all();
        $data['completed_tasks'] = Task::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
            ->where('status', TaskStatus::Completed->value)->latest('completed_at')->limit(10)->pluck('title')->all();

        $data = $this->fit(array_filter($data, fn ($v) => $v !== [] && $v !== null), $maxChars);
        $evidence = $this->onlyReferenced($evidence, $data);

        return new BusinessContext($data, $evidence, $this->hash($data), $scan?->getKey(), $coverage);
    }

    /** Trims less important sections until the JSON fits $maxChars. */
    private function fit(array $data, int $maxChars): array
    {
        for ($step = 0; $step < 8 && mb_strlen((string) json_encode($data, JSON_UNESCAPED_UNICODE)) > $maxChars; $step++) {
            match ($step) {
                0 => $data['score_history'] = [],
                1 => $data['existing_recommendations'] = array_slice($data['existing_recommendations'] ?? [], 0, 5),
                2 => $data['evidence'] = array_slice($data['evidence'] ?? [], 0, 30),
                3 => isset($data['reviews']['items']) ? $data['reviews']['items'] = array_map(fn ($r) => array_merge($r, ['text' => mb_substr((string) $r['text'], 0, 150)]), $data['reviews']['items']) : null,
                4 => $data['findings'] = array_slice($data['findings'] ?? [], 0, 15),
                5 => $data['competitors'] = array_slice($data['competitors'] ?? [], 0, 3),
                6 => $data['evidence'] = array_slice($data['evidence'] ?? [], 0, 15),
                7 => $data['missing'] = array_slice($data['missing'] ?? [], 0, 5),
            };
        }

        return array_filter($data, fn ($v) => $v !== [] && $v !== null);
    }

    /** Keeps only evidence ids that still appear in the (trimmed) data. */
    private function onlyReferenced(array $evidence, array $data): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);

        return array_filter($evidence, fn ($id) => str_contains($json, '"'.$id.'"'), ARRAY_FILTER_USE_KEY);
    }

    /** Canonical (key-order independent) hash of context data. */
    public function hash(array $data): string
    {
        $canonical = function ($v) use (&$canonical) {
            if (! is_array($v)) {
                return $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($canonical, $v);
        };

        return hash('sha256', json_encode($canonical($data), JSON_UNESCAPED_UNICODE));
    }

    private function compactValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $json = json_encode($value, JSON_UNESCAPED_UNICODE);

            return mb_strlen((string) $json) > 200 ? mb_substr((string) $json, 0, 200).'…' : $value;
        }

        return is_string($value) ? mb_substr(strip_tags($value), 0, 200) : $value;
    }

    /** Removes e-mail addresses, phone numbers and links from review text. */
    public function scrubPersonal(string $text): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', '[email]', $text) ?? '';
        $text = preg_replace('/(?:\+?\d[\d\s\-().]{7,}\d)/u', '[phone]', $text) ?? '';
        $text = preg_replace('/\bhttps?:\/\/\S+|\bwww\.\S+/iu', '[link]', $text) ?? '';

        return trim($text);
    }

    /** @return array{source: string, label: string, value: mixed, availability: string|null, collected_at: string|null, scan_result_id: int|null, scan_finding_id: int|null} */
    private function meta(string $source, string $label, mixed $value, ?string $availability, ?string $collectedAt, ?int $scanResultId = null, ?int $scanFindingId = null): array
    {
        return [
            'source' => $source,
            'label' => mb_substr($label, 0, 200),
            'value' => $value,
            'availability' => $availability,
            'collected_at' => $collectedAt,
            'scan_result_id' => $scanResultId,
            'scan_finding_id' => $scanFindingId,
        ];
    }
}
