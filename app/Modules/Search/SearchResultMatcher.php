<?php

namespace App\Modules\Search;

use App\Enums\CompetitorStatus;
use App\Enums\SearchResultType;
use App\Models\Business;
use App\Models\Competitor;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Data\SearchResultItem;

/**
 * Decides whether a search result belongs to the business or to a confirmed competitor.
 * Organic and paid results match by domain (website + domain aliases, subdomains included).
 * Local-pack results usually have no URL, so they may also match by name (official or alternative)
 * with a high similarity threshold.
 */
class SearchResultMatcher
{
    private const NAME_THRESHOLD = 0.85;

    /** @var list<string> */
    private array $businessDomains;

    /** @var list<string> */
    private array $businessNames;

    /** @var list<array{id: int, domain: string|null, name: string}> */
    private array $competitors;

    public function __construct(Business $business)
    {
        $this->businessDomains = $business->ownedDomains();
        $this->businessNames = $business->allNames();
        $this->competitors = $business->competitors()
            ->where('status', CompetitorStatus::Active->value)
            ->get(['id', 'domain', 'website_url', 'name'])
            ->map(fn (Competitor $c) => ['id' => $c->id, 'domain' => $c->domain ?? Normalizer::domain($c->website_url), 'name' => $c->name])
            ->all();
    }

    /** @return array{is_business: bool, matched_by: string|null, competitor_id: int|null} */
    public function match(SearchResultItem $item): array
    {
        $domain = Normalizer::domain($item->domain ?: $item->url);

        foreach ($this->businessDomains as $owned) {
            if ($domain && $this->sameSite($domain, $owned)) {
                return ['is_business' => true, 'matched_by' => $owned === ($this->businessDomains[0] ?? null) ? 'domain' : 'alias', 'competitor_id' => null];
            }
        }
        if ($item->type === SearchResultType::LocalPack && $this->nameMatches($item->title, $this->businessNames)) {
            return ['is_business' => true, 'matched_by' => 'name', 'competitor_id' => null];
        }

        foreach ($this->competitors as $competitor) {
            if ($domain && $competitor['domain'] && $this->sameSite($domain, $competitor['domain'])) {
                return ['is_business' => false, 'matched_by' => 'domain', 'competitor_id' => $competitor['id']];
            }
            if ($item->type === SearchResultType::LocalPack && $this->nameMatches($item->title, [$competitor['name']])) {
                return ['is_business' => false, 'matched_by' => 'name', 'competitor_id' => $competitor['id']];
            }
        }

        return ['is_business' => false, 'matched_by' => null, 'competitor_id' => null];
    }

    private function sameSite(string $domain, string $owned): bool
    {
        return $domain === $owned || str_ends_with($domain, '.'.$owned);
    }

    /** @param list<string> $names */
    private function nameMatches(string $title, array $names): bool
    {
        foreach ($names as $name) {
            if ($name !== '' && Normalizer::nameSimilarity($title, $name) >= self::NAME_THRESHOLD) {
                return true;
            }
        }

        return false;
    }
}
