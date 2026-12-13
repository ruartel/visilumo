<?php

namespace App\Modules\Scans\Steps;

use App\Enums\Feature;
use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\BusinessKeyword;
use App\Models\Scan;
use App\Models\ScanKeywordResult;
use App\Modules\Billing\EntitlementService;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchQuery;
use Illuminate\Support\Collection;

/** Checks where the business website ranks for each active keyword. Not found = NULL, never guessed. */
class SearchVisibilityStep implements ScanStepHandler
{
    public function __construct(
        private readonly SearchProviderInterface $search,
        private readonly EntitlementService $entitlements,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::SearchVisibility;
    }

    public function plannedCalls(Business $business): array
    {
        return [[$this->search->key(), 'search.query', $this->keywords($business)->count()]];
    }

    public function handle(Scan $scan, Business $business): array
    {
        $keywords = $this->keywords($business);
        if ($keywords->isEmpty()) {
            throw new StepSkipped('no_keywords');
        }

        $domain = $business->domain();
        $depth = (int) config('visilumo.scans.search_depth', 20);
        $city = $business->primaryLocation()->value('city') ?? ($business->service_areas[0] ?? null);
        $done = $scan->keywordResults()->pluck('keyword')->all();

        foreach ($keywords as $keyword) {
            if (in_array($keyword->keyword, $done, true)) {
                continue; // Already checked in an earlier attempt.
            }

            $set = $this->search->search(new SearchQuery(
                keyword: $keyword->keyword,
                locale: $keyword->locale,
                countryCode: $business->country_code ?? 'IL',
                city: $city,
                limit: $depth,
                targetDomain: $domain,
            ));

            $position = $domain ? $set->positionOf($domain) : null;
            $resultUrl = null;
            foreach ($set->items as $item) {
                if ($item->position === $position) {
                    $resultUrl = $item->url;
                }
            }

            $result = new ScanKeywordResult([
                'business_keyword_id' => $keyword->getKey(),
                'keyword' => $keyword->keyword,
                'locale' => $keyword->locale,
                'position' => $position,
                'checked_depth' => count($set->items),
                'result_url' => $resultUrl ? mb_substr($resultUrl, 0, 2048) : null,
                'top_domains' => array_slice(array_map(fn ($i) => $i->domain, $set->items), 0, 10),
                'provider' => $set->provider,
                'provenance' => $set->provenance,
                'checked_at' => $set->fetchedAt,
            ]);
            $result->scan()->associate($scan);
            $result->organization_id = $scan->organization_id;
            $result->save();
        }

        $results = $scan->keywordResults()->get();
        $found = $results->whereNotNull('position');

        return [
            'checked' => $results->count(),
            'found' => $found->count(),
            'top3' => $found->where('position', '<=', 3)->count(),
            'top10' => $found->where('position', '<=', 10)->count(),
            'average_position' => $found->isNotEmpty() ? round($found->avg('position'), 1) : null,
            'has_website' => $domain !== null,
            'provenance' => $results->first()?->provenance->value,
        ];
    }

    /** @return Collection<int, BusinessKeyword> */
    private function keywords(Business $business): Collection
    {
        $limit = $this->entitlements->limit($business->organization, Feature::MaxKeywordsPerBusiness);

        return $business->keywords()
            ->where('is_active', true)
            ->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit($limit))
            ->get();
    }
}
