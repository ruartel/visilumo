<?php

namespace App\Modules\Scans\Steps;

use App\Enums\DataProvenance;
use App\Enums\KeywordIntent;
use App\Enums\ScanStepKey;
use App\Enums\SearchResultType;
use App\Models\Business;
use App\Models\BusinessKeyword;
use App\Models\Scan;
use App\Models\SearchQuery;
use App\Models\SearchResult;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchRequest;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Search\SearchResultMatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Runs each active keyword (by priority, within plan limits) through the search provider and stores the
 * full context and every organic, paid and local-pack result separately. "Not found" means not found in
 * the checked depth: it is stored as NULL, never as a guessed position.
 */
class CollectSearchResultsStep implements ScanStepHandler
{
    public function __construct(private readonly SearchProviderInterface $search) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::CollectSearchResults;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return [[$this->search->key(), 'search.query', $this->keywords($business, $scope)->count()]];
    }

    public function handle(Scan $scan, Business $business): array
    {
        $keywords = $this->keywords($business, $scan->scope ?? []);
        if ($keywords->isEmpty()) {
            throw new StepSkipped('no_keywords');
        }

        $matcher = new SearchResultMatcher($business);
        $depth = (int) $scan->scopeValue('max_results', 20);
        $city = $business->primaryLocation()->value('city') ?? ($business->service_areas[0] ?? null);
        $done = $scan->searchQueries()->where('status', 'completed')->get(['keyword', 'language', 'device'])
            ->map(fn ($q) => $q->keyword.'|'.$q->language.'|'.$q->device)->all();
        $failed = 0;
        $blocked = false;

        foreach ($keywords as $keyword) {
            $context = $keyword->keyword.'|'.$keyword->locale.'|'.$keyword->device;
            if (in_array($context, $done, true)) {
                continue; // Already collected in an earlier attempt.
            }

            $request = new SearchRequest(
                keyword: $keyword->keyword,
                locale: $keyword->locale,
                countryCode: $business->country_code ?? 'IL',
                city: $keyword->location ?: $city,
                limit: $depth,
                targetDomain: $business->domain(),
                device: $keyword->device ?: 'mobile',
            );

            try {
                $set = $this->search->search($request);
            } catch (ProviderRequestFailed $e) {
                $this->storeQuery($scan, $business, $keyword, $request, 'failed', error: $e->errorCode);
                $failed++;

                continue;
            } catch (ApiCallBlocked $e) {
                if (count($done) === 0) {
                    throw $e;
                }
                $blocked = true;
                break;
            }

            DB::transaction(function () use ($scan, $business, $keyword, $request, $set, $matcher) {
                $query = $this->storeQuery($scan, $business, $keyword, $request, 'completed', $set->provider, $set->provenance, $set->fetchedAt);
                $query->results()->delete();

                $positions = [];
                foreach ($set->items as $item) {
                    $match = $matcher->match($item);
                    $result = new SearchResult([
                        'result_type' => $item->type,
                        'position' => $item->position,
                        'title' => mb_substr($item->title, 0, 512),
                        'url' => mb_substr($item->url, 0, 2048),
                        'domain' => mb_substr($item->domain, 0, 255),
                        'description' => $item->snippet !== null ? mb_substr($item->snippet, 0, 1000) : null,
                    ] + $match);
                    $result->search_query_id = $query->getKey();
                    $result->organization_id = $scan->organization_id;
                    $result->save();

                    if ($match['is_business']) {
                        $positions[$item->type->value] = min($positions[$item->type->value] ?? PHP_INT_MAX, $item->position);
                    }
                }

                $query->forceFill([
                    'organic_position' => $positions[SearchResultType::Organic->value] ?? null,
                    'local_pack_position' => $positions[SearchResultType::LocalPack->value] ?? null,
                    'paid_position' => $positions[SearchResultType::Paid->value] ?? null,
                    'organic_count' => count($set->ofType(SearchResultType::Organic)),
                    'paid_count' => count($set->ofType(SearchResultType::Paid)),
                    'local_pack_count' => count($set->ofType(SearchResultType::LocalPack)),
                ])->save();

                $keyword->forceFill(['last_scanned_at' => now()])->save();
            });
            $done[] = $context;
        }

        $queries = $scan->searchQueries()->get();
        $completed = $queries->where('status', 'completed');
        $found = $completed->whereNotNull('organic_position');

        if ($completed->isEmpty() && $failed > 0) {
            throw new ProviderRequestFailed($this->search->key(), 'all_queries_failed');
        }

        return [
            'checked' => $completed->count(),
            'failed' => $failed,
            'stopped' => $blocked ? 'api_blocked' : null,
            'found_organic' => $found->count(),
            'in_local_pack' => $completed->whereNotNull('local_pack_position')->count(),
            'top3' => $found->where('organic_position', '<=', 3)->count(),
            'top10' => $found->where('organic_position', '<=', 10)->count(),
            'has_website' => $business->domain() !== null,
        ];
    }

    private function storeQuery(
        Scan $scan,
        Business $business,
        BusinessKeyword $keyword,
        SearchRequest $request,
        string $status,
        ?string $provider = null,
        ?DataProvenance $provenance = null,
        ?\DateTimeInterface $collectedAt = null,
        ?string $error = null,
    ): SearchQuery {
        $query = SearchQuery::query()->firstOrNew([
            'scan_id' => $scan->getKey(),
            'keyword' => $request->keyword,
            'language' => $request->locale,
            'device' => $request->device,
        ]);
        $query->organization_id = $scan->organization_id;
        $query->fill([
            'business_id' => $business->getKey(),
            'business_keyword_id' => $keyword->getKey(),
            'intent' => $keyword->intent ?? KeywordIntent::Local,
            'country_code' => $request->countryCode,
            'location' => $request->city,
            'engine' => $request->engine,
            'max_results' => $request->limit,
            'provider' => $provider ?? $this->search->key(),
            'status' => $status,
            'provenance' => $provenance ?? DataProvenance::Missing,
            'error' => $error,
            'collected_at' => $collectedAt,
        ])->save();

        return $query;
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return Collection<int, BusinessKeyword>
     */
    private function keywords(Business $business, array $scope): Collection
    {
        $limit = $scope['max_keywords'] ?? null;

        return $business->keywords()
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit((int) $limit))
            ->get();
    }
}
