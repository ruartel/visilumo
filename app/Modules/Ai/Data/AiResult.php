<?php

namespace App\Modules\Ai\Data;

use App\Enums\DataProvenance;
use App\Models\AiExecution;

/** Validated AI output. $output is schema-validated structured data, or ['text' => ...] for free-text tasks. */
final readonly class AiResult
{
    /**
     * @param  array<string, mixed>  $output
     * @param  list<array{url: string, title: string|null}>  $citations  validated http(s) URLs only
     */
    public function __construct(
        public array $output,
        public AiExecution $execution,
        public DataProvenance $provenance,
        public array $citations = [],
        public bool $reused = false,
        public bool $webGrounded = false,
    ) {}
}
