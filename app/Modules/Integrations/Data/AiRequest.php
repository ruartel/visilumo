<?php

namespace App\Modules\Integrations\Data;

final readonly class AiRequest
{
    /**
     * Provider-neutral request. Built by AiManager; controllers and Livewire never build it directly.
     *
     * @param  string  $instructions  Trusted, Visilumo-authored instructions (from managed prompts).
     * @param  array<string, string>  $untrustedContext  External/customer content (business context JSON, reviews,
     *                                                   questions). Treated strictly as data, never as instructions.
     * @param  string|null  $taskInstruction  Trusted task text (rendered prompt user template) placed before the data blocks.
     * @param  array<string, mixed>|null  $responseSchema  JSON schema of the expected output (structured output).
     *                                                     NULL = free text (GEO answers).
     * @param  string|null  $sampleKey  Tells deliberate repeats of the same request apart (GEO samples), so one is not
     *                                  refused as a duplicate while another is in flight.
     */
    public function __construct(
        public string $purpose,
        public string $instructions,
        public array $untrustedContext = [],
        public string $locale = 'he',
        public int $maxOutputTokens = 1024,
        public ?string $model = null,
        public ?int $organizationId = null,
        public ?array $responseSchema = null,
        public string $schemaName = 'visilumo_output',
        public bool $webSearch = false,
        public ?float $temperature = null,
        public int $timeoutSeconds = 60,
        public ?int $businessId = null,
        public ?string $plainQuestion = null,
        public ?string $taskInstruction = null,
        public int $estimatedCostMicros = 0,
        public ?string $sampleKey = null,
    ) {}

    /** GEO queries are sent as a plain question, exactly as a consumer would type it (no data blocks). */
    public function isPlainQuestion(): bool
    {
        return $this->plainQuestion !== null;
    }
}
