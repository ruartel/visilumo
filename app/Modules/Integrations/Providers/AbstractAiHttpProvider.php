<?php

namespace App\Modules\Integrations\Providers;

use App\Enums\DataProvenance;
use App\Modules\Ai\AiCostEstimator;
use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\AiResponse;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Http\ProviderCall;
use App\Modules\Integrations\Http\ProviderHttpClient;
use App\Modules\Integrations\Support\PromptGuard;
use App\Modules\Integrations\Support\ProviderCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Shared plumbing of the real AI drivers: every call goes through ProviderHttpClient (cost guard,
 * rate limit, atomic budget reservation with the token-based estimate, retries on 429/5xx, settle with
 * the actual token cost, usage log). Drivers only build the provider payload and normalize the response.
 * Prompts and responses are never logged; errors are reduced to short codes.
 */
abstract class AbstractAiHttpProvider implements AiProviderInterface
{
    public function __construct(
        protected readonly ProviderHttpClient $http,
        protected readonly PromptGuard $guard,
        protected readonly ProviderCredentials $credentials,
        protected readonly AiCostEstimator $costs,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    abstract protected function send(PendingRequest $client, string $model, array $payload): Response;

    /** @return array<string, mixed> */
    abstract protected function payload(AiRequest $request): array;

    /**
     * Provider-neutral normalized response: text, citations, usage, finish_reason.
     *
     * @return array{text: string, citations: list<array{url: string, title: string|null}>, usage: array{input_tokens: int, output_tokens: int, cached_tokens: int, web_search_calls: int}, finish_reason: string|null, model: string|null}
     *
     * @throws ProviderRequestFailed
     */
    abstract protected function normalize(Response $response): array;

    public function generate(AiRequest $request): AiResponse
    {
        $model = (string) $request->model;
        if (! preg_match('/^[A-Za-z0-9._:\-\/]{1,100}$/', $model)) {
            throw new ProviderRequestFailed($this->key(), 'invalid_model');
        }

        $payload = $this->payload($request);
        $call = new ProviderCall(
            provider: $this->key(),
            operation: 'ai.generate',
            // Fingerprint is a hash only: prompts may contain customer data and are never stored.
            fingerprint: ['model' => $model, 'payload_sha256' => hash('sha256', json_encode($payload))] + ($request->sampleKey === null ? [] : ['sample' => $request->sampleKey]),
            requestType: $request->purpose,
            estimateMicros: $request->estimatedCostMicros,
            timeoutSeconds: $request->timeoutSeconds,
        );

        $normalized = $this->http->call(
            $call,
            fn ($client) => $this->send($client, $model, $payload),
            fn (Response $response) => $this->normalize($response),
            fn (Response $response, array $n) => $this->costs->actual(
                $this->key(), $model,
                $n['usage']['input_tokens'], $n['usage']['cached_tokens'], $n['usage']['output_tokens'], $n['usage']['web_search_calls'],
            ),
        );

        $u = $normalized['usage'];

        return new AiResponse(
            text: $normalized['text'],
            provider: $this->key(),
            model: $normalized['model'] ?? $model,
            inputTokens: $u['input_tokens'],
            outputTokens: $u['output_tokens'],
            costMicros: (int) ($this->costs->actual($this->key(), $model, $u['input_tokens'], $u['cached_tokens'], $u['output_tokens'], $u['web_search_calls']) ?? $request->estimatedCostMicros),
            provenance: DataProvenance::Recommendation,
            citations: $normalized['citations'],
            cachedTokens: $u['cached_tokens'],
            webSearchCalls: $u['web_search_calls'],
            finishReason: $normalized['finish_reason'],
            webGrounded: $request->webSearch,
        );
    }

    protected function systemText(AiRequest $request): string
    {
        return $request->isPlainQuestion() ? $this->guard->plainSystemPrompt($request) : $this->guard->systemPrompt($request);
    }

    /**
     * Keeps only the JSON-schema keywords every provider's structured-output mode accepts
     * (type, properties, required, additionalProperties, items, enum). Lengths, patterns and item
     * limits are still enforced locally by AiResponseValidator.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    protected function basicSchema(array $schema): array
    {
        $out = [];
        foreach (['type', 'enum', 'required', 'additionalProperties'] as $key) {
            if (array_key_exists($key, $schema)) {
                $out[$key] = $schema[$key];
            }
        }
        if (isset($schema['properties'])) {
            $out['properties'] = array_map(fn ($p) => $this->basicSchema($p), $schema['properties']);
        }
        if (isset($schema['items'])) {
            $out['items'] = $this->basicSchema($schema['items']);
        }

        return $out;
    }

    protected function int(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
    }
}
