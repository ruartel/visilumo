<?php

namespace App\Modules\Scoring;

use App\Enums\ScoreCategory;

final readonly class CategoryScore
{
    /**
     * @param  int|null  $score  0-100, NULL when no input was available (excluded, never 0)
     * @param  int  $coverage  0-100 share of this category's inputs that were available
     * @param  array<string, mixed>  $inputs  metric => value used (or availability when not used)
     */
    public function __construct(
        public ScoreCategory $category,
        public ?int $score,
        public int $coverage,
        public array $inputs,
    ) {}
}
