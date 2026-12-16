<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Data\AiCapabilities;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * OpenAI Responses API (POST https://api.openai.com/v1/responses), per the official API reference:
 * "instructions" + "input", "max_output_tokens", structured output via text.format json_schema,
 * the hosted "web_search" tool, usage.input_tokens / output_tokens / input_tokens_details.cached_tokens,
 * url_citation annotations on output_text. store=false: Visilumo does not keep responses at OpenAI.
 *
 * Built from documentation and contract-tested with Http::fake; NOT verified against the live API.
 */
class OpenAiProvider extends AbstractAiHttpProvider
{
    public const ENDPOINT = 'https://api.openai.com/v1/responses';

    public function key(): string
    {
        return 'openai';
    }

    public function capabilities(): AiCapabilities
    {
        return new AiCapabilities(structuredOutput: true, webSearch: true, citations: true, streaming: true, temperature: true);
    }

    protected function payload(AiRequest $request): array
    {
        $payload = [
            'model' => $request->model,
            'instructions' => $this->systemText($request),
            'input' => $this->guard->userMessage($request),
            'max_output_tokens' => $request->maxOutputTokens,
            'store' => false,
        ];
        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }
        if ($request->responseSchema !== null) {
            $payload['text'] = ['format' => [
                'type' => 'json_schema',
                'name' => preg_replace('/[^a-z0-9_]/', '_', $request->schemaName),
                'schema' => $this->basicSchema($request->responseSchema),
                'strict' => false,
            ]];
        }
        if ($request->webSearch) {
            $payload['tools'] = [['type' => 'web_search']];
        }

        return $payload;
    }

    protected function send(PendingRequest $client, string $model, array $payload): Response
    {
        return $client->withToken($this->credentials->get('openai', 'api_key'))->post(self::ENDPOINT, $payload);
    }

    protected function normalize(Response $response): array
    {
        $json = $response->json();
        if (! is_array($json) || ! isset($json['output']) || ! is_array($json['output'])) {
            throw new ProviderRequestFailed('openai', 'invalid_response');
        }

        $text = '';
        $citations = [];
        $searches = 0;
        foreach ($json['output'] as $item) {
            if (($item['type'] ?? null) === 'web_search_call') {
                $searches++;
            }
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    throw new ProviderRequestFailed('openai', 'refusal');
                }
                if (($part['type'] ?? null) === 'output_text') {
                    $text .= (string) ($part['text'] ?? '');
                    foreach ((array) ($part['annotations'] ?? []) as $a) {
                        if (($a['type'] ?? null) === 'url_citation' && is_string($a['url'] ?? null)) {
                            $citations[] = ['url' => $a['url'], 'title' => is_string($a['title'] ?? null) ? $a['title'] : null];
                        }
                    }
                }
            }
        }

        $usage = (array) ($json['usage'] ?? []);

        return [
            'text' => $text,
            'citations' => $citations,
            'usage' => [
                'input_tokens' => $this->int($usage['input_tokens'] ?? 0),
                'output_tokens' => $this->int($usage['output_tokens'] ?? 0),
                'cached_tokens' => $this->int($usage['input_tokens_details']['cached_tokens'] ?? 0),
                'web_search_calls' => $searches,
            ],
            'finish_reason' => is_string($json['status'] ?? null) ? $json['status'] : null,
            'model' => is_string($json['model'] ?? null) ? $json['model'] : null,
        ];
    }
}
