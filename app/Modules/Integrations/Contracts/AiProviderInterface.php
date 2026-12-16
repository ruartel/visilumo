<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\AiCapabilities;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\AiResponse;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;

/**
 * Large language model provider (OpenAI, Anthropic Claude, Google Gemini, fake).
 *
 * Implementations MUST:
 * - send AiRequest::$untrustedContext only inside the delimited data block built by PromptGuard,
 *   never concatenated into system instructions;
 * - go through ProviderHttpClient (cost guard, atomic budget reservation, retries, usage);
 * - report token usage so cost can be tracked;
 * - never log full prompts containing customer data, and never return provider-specific formats.
 */
interface AiProviderInterface
{
    public function key(): string;

    public function capabilities(): AiCapabilities;

    /**
     * @throws ApiCallBlocked
     * @throws TransientProviderError
     * @throws ProviderRequestFailed
     */
    public function generate(AiRequest $request): AiResponse;
}
