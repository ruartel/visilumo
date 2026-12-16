<?php

namespace App\Modules\Scoring;

final readonly class ScoreResult
{
    /**
     * @param  list<CategoryScore>  $categories
     * @param  array<string, int>  $weights
     */
    public function __construct(
        public ?int $overall,
        public int $coverage,
        public bool $isPartial,
        public bool $simulated,
        public string $version,
        public array $weights,
        public array $categories,
    ) {}
}
