<?php

namespace App\Modules\Integrations\Data;

/**
 * What a provider driver supports. Callers must check before relying on a capability:
 * not every provider supports every feature (e.g. web grounding, native structured output).
 */
final readonly class AiCapabilities
{
    public function __construct(
        public bool $textGeneration = true,
        public bool $structuredOutput = false,
        public bool $webSearch = false,
        public bool $citations = false,
        public bool $streaming = false,
        public bool $tokenUsage = true,
        public bool $temperature = true,
    ) {}

    /** @return array<string, bool> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
