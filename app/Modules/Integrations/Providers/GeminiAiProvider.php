<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Data\AiCapabilities;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Google Gemini API generateContent
 * (POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent) per the official docs:
 * x-goog-api-key header, systemInstruction + contents, generationConfig (maxOutputTokens, temperature,
 * responseMimeType application/json + responseJsonSchema), Grounding with Google Search (tools google_search),
 * usageMetadata (promptTokenCount, candidatesTokenCount, thoughtsTokenCount, cachedContentTokenCount),
 * groundingMetadata.groundingChunks[].web for citations.
 *
 * Built from documentation and contract-tested with Http::fake; NOT verified against the live API.
 */
class GeminiAiProvider extends AbstractAiHttpProvider
{
    public const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function key(): string
    {
        return 'gemini';
    }

    public function capabilities(): AiCapabilities
    {
        return new AiCapabilities(structuredOutput: true, webSearch: true, citations: true, streaming: true, temperature: true);
    }

    protected function payload(AiRequest $request): array
    {
        $config = ['maxOutputTokens' => $request->maxOutputTokens];
        if ($request->temperature !== null) {
            $config['temperature'] = $request->temperature;
        }
        if ($request->responseSchema !== null) {
            $config['responseMimeType'] = 'application/json';
            $config['responseJsonSchema'] = $this->basicSchema($request->responseSchema);
        }

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $this->systemText($request)]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $this->guard->userMessage($request)]]]],
            'generationConfig' => $config,
        ];
        if ($request->webSearch) {
            $payload['tools'] = [['google_search' => (object) []]];
        }

        return $payload;
    }

    protected function send(PendingRequest $client, string $model, array $payload): Response
    {
        if (! preg_match('/^[a-z0-9.\-]{1,80}$/', $model)) {
            throw new ProviderRequestFailed('gemini', 'invalid_model');
        }

        return $client->withHeaders(['x-goog-api-key' => $this->credentials->get('gemini', 'api_key')])
            ->post(self::BASE.$model.':generateContent', $payload);
    }

    protected function normalize(Response $response): array
    {
        $json = $response->json();
        $candidate = $json['candidates'][0] ?? null;
        if (! is_array($json) || ! is_array($candidate)) {
            throw new ProviderRequestFailed('gemini', 'invalid_response');
        }
        if (in_array($candidate['finishReason'] ?? null, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'], true)) {
            throw new ProviderRequestFailed('gemini', 'refusal');
        }

        $text = '';
        foreach ((array) ($candidate['content']['parts'] ?? []) as $part) {
            if (is_string($part['text'] ?? null) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }

        $citations = [];
        $grounding = (array) ($candidate['groundingMetadata'] ?? []);
        foreach ((array) ($grounding['groundingChunks'] ?? []) as $chunk) {
            if (is_string($chunk['web']['uri'] ?? null)) {
                $citations[] = ['url' => $chunk['web']['uri'], 'title' => is_string($chunk['web']['title'] ?? null) ? $chunk['web']['title'] : null];
            }
        }

        $usage = (array) ($json['usageMetadata'] ?? []);

        return [
            'text' => $text,
            'citations' => $citations,
            'usage' => [
                'input_tokens' => $this->int($usage['promptTokenCount'] ?? 0),
                // Thinking tokens are billed as output.
                'output_tokens' => $this->int($usage['candidatesTokenCount'] ?? 0) + $this->int($usage['thoughtsTokenCount'] ?? 0),
                'cached_tokens' => $this->int($usage['cachedContentTokenCount'] ?? 0),
                // Billed per grounded prompt; counted once when grounding was used.
                'web_search_calls' => ($grounding['webSearchQueries'] ?? []) !== [] ? 1 : 0,
            ],
            'finish_reason' => is_string($candidate['finishReason'] ?? null) ? $candidate['finishReason'] : null,
            'model' => is_string($json['modelVersion'] ?? null) ? $json['modelVersion'] : null,
        ];
    }
}
