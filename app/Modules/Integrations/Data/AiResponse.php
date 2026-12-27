<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

/** Provider-neutral AI response. Provider-specific response formats never leave the driver. */
final readonly class AiResponse
{
    /**
     * @param  list<array{url: string, title: string|null}>  $citations  Source citations reported by the provider (unvalidated).
     */
    public function __construct(
        public string $text,
        public string $provider,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $costMicros,
        public DataProvenance $provenance = DataProvenance::Recommendation,
        public array $citations = [],
        public int $cachedTokens = 0,
        public int $webSearchCalls = 0,
        public ?string $finishReason = null,
        public bool $webGrounded = false,
    ) {}

    /** The provider stopped at the output-token limit (OpenAI, Anthropic, Gemini values). */
    public function truncated(): bool
    {
        return in_array($this->finishReason, ['incomplete', 'max_tokens', 'MAX_TOKENS'], true);
    }
}
