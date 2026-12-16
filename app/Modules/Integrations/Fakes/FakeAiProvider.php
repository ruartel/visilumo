<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Data\AiCapabilities;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\AiResponse;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Integrations\Support\PromptGuard;
use Throwable;

/**
 * Deterministic, offline AI provider for local development, demos and tests. It reads the same
 * business context a real model would receive and returns schema-valid output built only from that
 * context (FakeAiResponder), so the whole Phase 3 workflow runs without credentials. Everything it
 * produces is labelled Simulated and never presented as real analysis.
 *
 * Tests can script raw responses (script()) or failures (fail()) per task to exercise validation,
 * retries, fallback and prompt-injection handling.
 */
class FakeAiProvider implements AiProviderInterface
{
    /** @var list<AiRequest> */
    public array $requests = [];

    /** @var array<string, list<string|Throwable|callable>> */
    private array $scripted = [];

    private int $calls = 0;

    public function __construct(
        private readonly PromptGuard $guard,
        private readonly ApiUsageRecorder $usage,
        private readonly FakeAiResponder $responder,
    ) {}

    public function key(): string
    {
        return 'fake';
    }

    public function capabilities(): AiCapabilities
    {
        return new AiCapabilities(structuredOutput: true, webSearch: true, citations: true, streaming: false, temperature: true);
    }

    /** Queue a raw response text (or a Throwable to throw, or a callable(AiRequest): string) for the next call of $task. */
    public function script(string $task, string|Throwable|callable $response): static
    {
        $this->scripted[$task][] = $response;

        return $this;
    }

    public function fail(string $task, Throwable $error): static
    {
        return $this->script($task, $error);
    }

    public function generate(AiRequest $request): AiResponse
    {
        $this->requests[] = $request;
        $this->calls++;

        $system = $request->isPlainQuestion() ? $this->guard->plainSystemPrompt($request) : $this->guard->systemPrompt($request);
        $user = $this->guard->userMessage($request);
        $inputTokens = (int) ceil((mb_strlen($system) + mb_strlen($user)) / 4);

        $citations = [];
        if (! empty($this->scripted[$request->purpose])) {
            $next = array_shift($this->scripted[$request->purpose]);
            if ($next instanceof Throwable) {
                throw $next;
            }
            $text = is_callable($next) && ! is_string($next) ? (string) $next($request) : (string) $next;
        } else {
            [$text, $citations] = $this->responder->respond($request, $this->calls);
        }

        $outputTokens = (int) ceil(mb_strlen($text) / 4);

        $this->usage->record('fake', 'ai.generate', [
            'organization_id' => $request->organizationId,
            'business_id' => $request->businessId,
            'units' => $inputTokens + $outputTokens,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cached_tokens' => 0,
            'web_search_calls' => $request->webSearch ? 1 : 0,
            'request_type' => $request->purpose,
        ]);

        return new AiResponse(
            text: $text,
            provider: $this->key(),
            model: $request->model ?? 'fake-model-1',
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            costMicros: 0,
            provenance: DataProvenance::Simulated,
            citations: $citations,
            webSearchCalls: $request->webSearch ? 1 : 0,
            finishReason: 'completed',
            webGrounded: $request->webSearch,
        );
    }
}
