<?php

namespace App\Modules\Integrations\Providers;

use App\Enums\DataProvenance;
use App\Enums\SearchResultType;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchRequest;
use App\Modules\Integrations\Data\SearchResultItem;
use App\Modules\Integrations\Data\SearchResultSet;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Http\ProviderCall;
use App\Modules\Integrations\Http\ProviderHttpClient;
use App\Modules\Integrations\Support\ProviderCredentials;
use DateTimeImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * DataForSEO SERP API, Google Organic "Live Advanced" (licensed SERP data; Visilumo never scrapes Google).
 *
 * Based on the official documentation (verified 2026-12-13): POST https://api.dataforseo.com/v3/serp/google/organic/live/advanced
 * with HTTP Basic auth and a JSON array containing ONE task: keyword, location_code, language_code, device, depth.
 * The response carries the charged cost in USD (top-level and per task) which is recorded as the actual cost.
 * Items have their own type (organic, paid, local_pack, ...) and rank_group (position within that type).
 * Location and language codes come from config: verify them with the DataForSEO locations/languages endpoints.
 */
class DataForSeoSearchProvider implements SearchProviderInterface
{
    private const ENDPOINT = 'https://api.dataforseo.com/v3/serp/google/organic/live/advanced';

    private const TYPES = ['organic' => SearchResultType::Organic, 'paid' => SearchResultType::Paid, 'local_pack' => SearchResultType::LocalPack];

    public function __construct(
        private readonly ProviderHttpClient $http,
        private readonly ProviderCredentials $credentials,
    ) {}

    public function key(): string
    {
        return 'dataforseo';
    }

    public function search(SearchRequest $query): SearchResultSet
    {
        $locationCode = config('visilumo.dataforseo.location_codes.'.strtoupper($query->countryCode));
        $languageCode = config('visilumo.dataforseo.language_codes.'.$query->locale, $query->locale);
        if (! $locationCode) {
            throw new ProviderRequestFailed($this->key(), 'unsupported_location');
        }

        // City-level targeting needs an exact DataForSEO location; the keyword itself usually carries the city.
        $task = [
            'keyword' => mb_substr($query->keyword, 0, 700),
            'location_code' => (int) $locationCode,
            'language_code' => $languageCode,
            'device' => $query->device === 'desktop' ? 'desktop' : 'mobile',
            'depth' => max(10, min(100, $query->limit)),
        ];
        $login = $this->credentials->get($this->key(), 'login');
        $password = $this->credentials->get($this->key(), 'password');

        $data = $this->http->call(
            new ProviderCall($this->key(), 'search.query', $task, 'serp_organic_live'),
            fn (PendingRequest $client) => $client->withBasicAuth($login, $password)->post(self::ENDPOINT, [$task]),
            fn (Response $response) => $this->normalize($response->json()),
            fn (Response $response, array $normalized) => $normalized['cost_micros'],
        );

        $items = array_map(fn (array $i) => new SearchResultItem(
            position: $i['position'],
            title: $i['title'],
            url: $i['url'],
            domain: $i['domain'],
            snippet: $i['description'],
            type: SearchResultType::from($i['type']),
        ), $data['items']);

        return new SearchResultSet($query, $items, $this->key(), new DateTimeImmutable($data['datetime'] ?? 'now'), DataProvenance::Verified);
    }

    /**
     * @param  mixed  $json
     * @return array{items: list<array<string, mixed>>, cost_micros: int|null, datetime: string|null}
     */
    private function normalize($json): array
    {
        if (! is_array($json) || ($json['status_code'] ?? null) !== 20000) {
            throw new ProviderRequestFailed($this->key(), 'provider_status_'.(int) (is_array($json) ? ($json['status_code'] ?? 0) : 0));
        }
        $task = $json['tasks'][0] ?? null;
        if (! is_array($task) || ($task['status_code'] ?? null) !== 20000) {
            throw new ProviderRequestFailed($this->key(), 'task_status_'.(int) (is_array($task) ? ($task['status_code'] ?? 0) : 0));
        }
        $result = $task['result'][0] ?? [];

        $items = [];
        $counters = [];
        foreach ((array) ($result['items'] ?? []) as $item) {
            if (! is_array($item) || ! isset(self::TYPES[$item['type'] ?? ''])) {
                continue; // Other SERP features (videos, people also ask, ...) are not ranked results here.
            }
            $type = $item['type'];
            $counters[$type] = ($counters[$type] ?? 0) + 1;
            $url = is_string($item['url'] ?? null) ? $item['url'] : '';
            $domain = is_string($item['domain'] ?? null) ? $item['domain'] : (Normalizer::domain($url) ?? '');
            $items[] = [
                'type' => $type,
                'position' => is_int($item['rank_group'] ?? null) ? $item['rank_group'] : $counters[$type],
                'title' => mb_substr((string) ($item['title'] ?? ''), 0, 512),
                'url' => mb_substr($url, 0, 2048),
                'domain' => mb_strtolower(mb_substr($domain, 0, 255)),
                'description' => is_string($item['description'] ?? null) ? mb_substr($item['description'], 0, 1000) : null,
            ];
        }

        $cost = $json['cost'] ?? $task['cost'] ?? null;

        return [
            'items' => $items,
            'cost_micros' => is_numeric($cost) ? (int) round(((float) $cost) * 1_000_000) : null,
            'datetime' => is_string($result['datetime'] ?? null) ? $result['datetime'] : null,
        ];
    }
}
