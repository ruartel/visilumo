<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;
use DateTimeImmutable;

/**
 * Web performance result (e.g. PageSpeed Insights). Lab data comes from a synthetic Lighthouse run;
 * field data comes from real users (Chrome UX Report) and is often unavailable for small sites.
 * The two are never mixed. Every value is NULL when not returned; never estimated.
 */
final readonly class PerformanceResult
{
    /**
     * @param  array{lcp_ms?: int|null, fcp_ms?: int|null, cls?: float|null, tbt_ms?: int|null, speed_index_ms?: int|null, tti_ms?: int|null}  $labMetrics
     * @param  array<string, array{percentile: int|float|null, category: string|null}>|null  $fieldMetrics  e.g. lcp_ms, cls, inp_ms, fcp_ms
     * @param  'url'|'origin'|null  $fieldScope
     */
    public function __construct(
        public string $url,
        public string $strategy,
        public string $provider,
        public DataProvenance $provenance,
        public ?int $performanceScore = null,
        public ?int $accessibilityScore = null,
        public ?int $bestPracticesScore = null,
        public ?int $seoScore = null,
        public array $labMetrics = [],
        public ?array $fieldMetrics = null,
        public ?string $fieldScope = null,
        public ?string $fieldOverallCategory = null,
        public ?string $finalUrl = null,
        public ?string $lighthouseVersion = null,
        public ?DateTimeImmutable $analyzedAt = null,
    ) {}
}
