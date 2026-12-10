<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

final readonly class WebsiteAuditResult
{
    /**
     * Scores are 0-100, or null when the provider did not return the category.
     *
     * @param  array<string, int|float|string|null>  $metrics
     */
    public function __construct(
        public string $url,
        public string $strategy,
        public string $provider,
        public DataProvenance $provenance,
        public ?int $performanceScore = null,
        public ?int $seoScore = null,
        public ?int $accessibilityScore = null,
        public ?int $bestPracticesScore = null,
        public array $metrics = [],
    ) {}
}
