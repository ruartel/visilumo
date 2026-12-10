<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\AiResponse;

/**
 * Large language model provider (OpenAI, Anthropic Claude, ...).
 *
 * Implementations MUST:
 * - send AiRequest::$untrustedContext only inside the delimited data block built by PromptGuard,
 *   never concatenated into system instructions;
 * - report token usage so cost can be tracked;
 * - never log full prompts containing customer data at info level.
 */
interface AiProviderInterface
{
    public function key(): string;

    public function generate(AiRequest $request): AiResponse;
}
