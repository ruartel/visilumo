<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Data\AiCapabilities;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Anthropic Messages API (POST https://api.anthropic.com/v1/messages) per the official docs:
 * headers x-api-key and anthropic-version, "system" + one user message, structured output via
 * output_config.format json_schema, the server web search tool (web_search_20260318), usage
 * input_tokens / output_tokens / cache_read_input_tokens / server_tool_use.web_search_requests,
 * citations on text blocks, stop_reason "refusal". API version 2026-10-21 rejects temperature, so the
 * driver never sends it.
 *
 * Raw HTTP instead of the PHP SDK on purpose: every paid call must go through ProviderHttpClient
 * (cost guard, atomic budgets). Built from documentation and contract-tested with Http::fake;
 * NOT verified against the live API.
 */
class AnthropicAiProvider extends AbstractAiHttpProvider
{
    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    public function key(): string
    {
        return 'anthropic';
    }

    public function capabilities(): AiCapabilities
    {
        return new AiCapabilities(structuredOutput: true, webSearch: true, citations: true, streaming: true, temperature: false);
    }

    protected function payload(AiRequest $request): array
    {
        $payload = [
            'model' => $request->model,
            'max_tokens' => $request->maxOutputTokens,
            'system' => $this->systemText($request),
            'messages' => [['role' => 'user', 'content' => $this->guard->userMessage($request)]],
        ];
        if ($request->responseSchema !== null) {
            $payload['output_config'] = ['format' => ['type' => 'json_schema', 'schema' => $this->basicSchema($request->responseSchema)]];
        }
        if ($request->webSearch) {
            $payload['tools'] = [['type' => 'web_search_20260318', 'name' => 'web_search', 'max_uses' => 3]];
        }

        return $payload;
    }

    protected function send(PendingRequest $client, string $model, array $payload): Response
    {
        return $client->withHeaders([
            'x-api-key' => $this->credentials->get('anthropic', 'api_key'),
            'anthropic-version' => (string) config('visilumo.ai.anthropic_version', '2026-10-21'),
        ])->post(self::ENDPOINT, $payload);
    }

    protected function normalize(Response $response): array
    {
        $json = $response->json();
        if (! is_array($json) || ! isset($json['content']) || ! is_array($json['content'])) {
            throw new ProviderRequestFailed('anthropic', 'invalid_response');
        }
        if (($json['stop_reason'] ?? null) === 'refusal') {
            throw new ProviderRequestFailed('anthropic', 'refusal');
        }

        $text = '';
        $citations = [];
        foreach ($json['content'] as $block) {
            if (($block['type'] ?? null) === 'text') {
                $text .= (string) ($block['text'] ?? '');
                foreach ((array) ($block['citations'] ?? []) as $c) {
                    if (is_string($c['url'] ?? null)) {
                        $citations[] = ['url' => $c['url'], 'title' => is_string($c['title'] ?? null) ? $c['title'] : null];
                    }
                }
            }
            if (($block['type'] ?? null) === 'web_search_tool_result' && is_array($block['content'] ?? null) && array_is_list($block['content'])) {
                foreach ($block['content'] as $result) {
                    if (($result['type'] ?? null) === 'web_search_result' && is_string($result['url'] ?? null)) {
                        $citations[] = ['url' => $result['url'], 'title' => is_string($result['title'] ?? null) ? $result['title'] : null];
                    }
                }
            }
        }

        $usage = (array) ($json['usage'] ?? []);
        $cached = $this->int($usage['cache_read_input_tokens'] ?? 0);

        return [
            'text' => $text,
            'citations' => $citations,
            'usage' => [
                // input_tokens excludes cache reads; total input = uncached + cached.
                'input_tokens' => $this->int($usage['input_tokens'] ?? 0) + $cached,
                'output_tokens' => $this->int($usage['output_tokens'] ?? 0),
                'cached_tokens' => $cached,
                'web_search_calls' => $this->int($usage['server_tool_use']['web_search_requests'] ?? 0),
            ],
            'finish_reason' => is_string($json['stop_reason'] ?? null) ? $json['stop_reason'] : null,
            'model' => is_string($json['model'] ?? null) ? $json['model'] : null,
        ];
    }
}
