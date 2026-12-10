<?php

namespace App\Modules\Integrations\Data;

final readonly class AiRequest
{
    /**
     * @param  string  $instructions  Trusted, Visibora-authored instructions (from managed prompts).
     * @param  array<string, string>  $untrustedContext  External/customer content (websites, reviews, search snippets).
     *                                                   Treated strictly as data, never as instructions.
     */
    public function __construct(
        public string $purpose,
        public string $instructions,
        public array $untrustedContext = [],
        public string $locale = 'he',
        public int $maxOutputTokens = 1024,
        public ?string $model = null,
        public ?int $organizationId = null,
    ) {}
}
