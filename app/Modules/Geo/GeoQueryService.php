<?php

namespace App\Modules\Geo;

use App\Enums\AiTaskType;
use App\Enums\Feature;
use App\Enums\GeoQueryType;
use App\Models\Business;
use App\Models\GeoQuery;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GEO monitoring questions: realistic questions a customer would ask an AI assistant.
 *
 * Rules: generic (non-branded) questions must not contain the business name (otherwise the answer is biased
 * and the mention rate meaningless); branded questions are allowed but are measured separately. Questions are
 * suggested deterministically from the business profile (free); the owner reviews, edits and activates them.
 * Editing the text bumps the version so old answers are never mixed with the new wording. The number of
 * active questions is limited by the plan (Feature::MaxGeoQueriesPerBusiness).
 */
class GeoQueryService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
        private readonly AiManager $ai,
    ) {}

    /**
     * Deterministic suggestions from category, city, services and goals.
     *
     * @return list<array{text: string, query_type: GeoQueryType, locale: string}>
     */
    public function suggest(Business $business, ?string $locale = null): array
    {
        $locale = in_array($locale, ['he', 'en'], true) ? $locale : ($business->locale ?: 'he');
        $he = $locale === 'he';
        $category = trim((string) $business->category) ?: ($he ? 'עסק' : 'business');
        $city = $business->primaryLocation()->withoutGlobalScopes()->where('organization_id', $business->organization_id)->value('city');
        $where = $city ? ($he ? 'ב'.$city : 'in '.$city) : ($he ? 'באזור שלי' : 'near me');
        $services = array_slice(array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) $business->services))), 0, 3);

        $out = [];
        $add = function (GeoQueryType $type, string $text) use (&$out, $locale) {
            $out[] = ['text' => mb_substr($text, 0, (int) config('visilumo.ai.geo.max_query_chars', 300)), 'query_type' => $type, 'locale' => $locale];
        };

        if ($he) {
            $add(GeoQueryType::LocalRecommendation, "אני מחפש {$category} מומלץ {$where}. מה אתה ממליץ?");
            $add(GeoQueryType::BestInCategory, "מה ה{$category} הכי טוב {$where}?");
            $add(GeoQueryType::PurchaseIntent, "אני צריך {$category} {$where} עם תור פנוי השבוע. למי כדאי לפנות?");
            $add(GeoQueryType::Comparison, "איך לבחור {$category} טוב {$where}, ואילו אפשרויות כדאי להשוות?");
            foreach ($services as $service) {
                $add(GeoQueryType::ServiceRecommendation, "איפה כדאי לעשות {$service} {$where}?");
            }
            if ($services !== []) {
                $add(GeoQueryType::Informational, "כמה עולה {$services[0]} {$where} ולמי כדאי לפנות?");
            }
            $add(GeoQueryType::ProblemSolving, "יש לי בעיה דחופה ואני צריך {$category} {$where}. מה האפשרויות?");
            $add(GeoQueryType::Branded, "מה ידוע על {$business->name}? האם הוא מומלץ?");
        } else {
            $add(GeoQueryType::LocalRecommendation, "I'm looking for a recommended {$category} {$where}. What do you suggest?");
            $add(GeoQueryType::BestInCategory, "What is the best {$category} {$where}?");
            $add(GeoQueryType::PurchaseIntent, "I need a {$category} {$where} with availability this week. Who should I contact?");
            $add(GeoQueryType::Comparison, "How do I choose a good {$category} {$where}, and which options should I compare?");
            foreach ($services as $service) {
                $add(GeoQueryType::ServiceRecommendation, "Where should I go for {$service} {$where}?");
            }
            if ($services !== []) {
                $add(GeoQueryType::Informational, "How much does {$services[0]} cost {$where}, and who should I contact?");
            }
            $add(GeoQueryType::ProblemSolving, "I have an urgent problem and need a {$category} {$where}. What are my options?");
            $add(GeoQueryType::Branded, "What do you know about {$business->name}? Is it recommended?");
        }

        return $out;
    }

    /**
     * Optional AI suggestions (costs one AI call). Suggestions naming the business in a non-branded
     * question are dropped.
     *
     * @return list<array{text: string, query_type: GeoQueryType, locale: string}>
     */
    public function aiSuggestions(Business $business, ?User $user, string $locale): array
    {
        $result = $this->ai->run(new AiTaskRequest(
            task: AiTaskType::GeoQueryGeneration,
            business: $business,
            user: $user,
            context: ['business' => array_filter([
                'category' => $business->category,
                'services' => array_slice((array) $business->services, 0, 10),
                'service_areas' => array_slice((array) $business->service_areas, 0, 10),
            ])],
            locale: $locale,
        ));
        $out = [];
        foreach ((array) ($result->output['queries'] ?? []) as $item) {
            $type = GeoQueryType::from($item['query_type']);
            if (! $type->isBranded() && $this->mentionsBusiness($business, $item['text'])) {
                continue;
            }
            $out[] = ['text' => $item['text'], 'query_type' => $type, 'locale' => $item['locale']];
        }

        return $out;
    }

    /**
     * Saves the deterministic suggestions that do not exist yet (inactive). When the business has no active
     * questions, the first ones are activated up to the plan limit.
     */
    public function addSuggestions(Business $business, User $user, ?string $locale = null): int
    {
        $limit = $this->activeLimit($business);
        $existing = GeoQuery::withoutGlobalScopes()->where('organization_id', $business->organization_id)->where('business_id', $business->getKey())
            ->pluck('query_text')->map(fn ($t) => $this->normalize($t))->all();
        $active = $this->activeCount($business);
        $created = 0;

        foreach ($this->suggest($business, $locale) as $suggestion) {
            if (in_array($this->normalize($suggestion['text']), $existing, true)) {
                continue;
            }
            $activate = ! $suggestion['query_type']->isBranded() && ($limit === null || $active < $limit) && $active < 10;
            $this->persist(new GeoQuery, $business, $user, $suggestion['text'], $suggestion['query_type'], $suggestion['locale'], $activate, 'suggested');
            $active += $activate ? 1 : 0;
            $created++;
        }

        return $created;
    }

    /** @param array{query_text: string, query_type: string, locale: string, is_active?: bool} $data */
    public function create(Business $business, User $user, array $data): GeoQuery
    {
        $type = GeoQueryType::from($data['query_type']);
        $this->validateText($business, $data['query_text'], $type);
        if (! empty($data['is_active'])) {
            $this->ensureCanActivate($business);
        }
        $query = $this->persist(new GeoQuery, $business, $user, $data['query_text'], $type, $data['locale'], (bool) ($data['is_active'] ?? false), 'user');
        $this->audit->log('geo_query.created', $query, ['type' => $type->value], organizationId: $business->organization_id, userId: $user->getKey());

        return $query;
    }

    /** @param array{query_text: string, query_type: string, locale: string} $data */
    public function update(GeoQuery $query, User $user, array $data): GeoQuery
    {
        $business = Business::withoutGlobalScopes()->where('organization_id', $query->organization_id)->findOrFail($query->business_id);
        $type = GeoQueryType::from($data['query_type']);
        $this->validateText($business, $data['query_text'], $type);
        $changed = trim($data['query_text']) !== $query->query_text || $type !== $query->query_type || $data['locale'] !== $query->locale;
        if ($changed) {
            $query->forceFill([
                'query_text' => trim($data['query_text']),
                'query_type' => $type,
                'is_branded' => $type->isBranded(),
                'locale' => $data['locale'],
                'version' => $query->version + 1,
                'source' => 'user',
            ])->save();
            $this->audit->log('geo_query.updated', $query, ['version' => $query->version], organizationId: $query->organization_id, userId: $user->getKey());
        }

        return $query;
    }

    public function setActive(GeoQuery $query, User $user, bool $active): GeoQuery
    {
        if ($active && ! $query->is_active) {
            $business = Business::withoutGlobalScopes()->where('organization_id', $query->organization_id)->findOrFail($query->business_id);
            $this->ensureCanActivate($business);
        }
        $query->forceFill(['is_active' => $active])->save();

        return $query;
    }

    public function delete(GeoQuery $query, User $user): void
    {
        $this->audit->log('geo_query.deleted', $query, [], organizationId: $query->organization_id, userId: $user->getKey());
        $query->delete();
    }

    public function mentionsBusiness(Business $business, string $text): bool
    {
        $haystack = ' '.$this->normalize($text).' ';
        foreach (array_merge([$business->name], (array) $business->alternative_names) as $name) {
            $needle = $this->normalize((string) $name);
            if (mb_strlen($needle) >= 3 && preg_match('/(^|\s)[הבלומשכ]?'.preg_quote($needle, '/').'(\s|$)/u', $haystack)) {
                return true;
            }
        }
        $domain = $business->domain();

        return $domain && str_contains(mb_strtolower($text), mb_strtolower($domain));
    }

    public function activeLimit(Business $business): ?int
    {
        return $this->entitlements->limit(Organization::query()->findOrFail($business->organization_id), Feature::MaxGeoQueriesPerBusiness);
    }

    public function activeCount(Business $business): int
    {
        return GeoQuery::withoutGlobalScopes()->where('organization_id', $business->organization_id)->where('business_id', $business->getKey())->where('is_active', true)->count();
    }

    private function ensureCanActivate(Business $business): void
    {
        $this->entitlements->ensureAllowsAnother(Organization::query()->findOrFail($business->organization_id), Feature::MaxGeoQueriesPerBusiness, $this->activeCount($business));
    }

    private function validateText(Business $business, string $text, GeoQueryType $type): void
    {
        $text = trim($text);
        if (mb_strlen($text) < 5 || mb_strlen($text) > (int) config('visilumo.ai.geo.max_query_chars', 300)) {
            throw ValidationException::withMessages(['query_text' => __('geo.errors.length')]);
        }
        if (! $type->isBranded() && $this->mentionsBusiness($business, $text)) {
            throw ValidationException::withMessages(['query_text' => __('geo.errors.name_in_generic')]);
        }
    }

    private function persist(GeoQuery $query, Business $business, User $user, string $text, GeoQueryType $type, string $locale, bool $active, string $source): GeoQuery
    {
        return DB::transaction(function () use ($query, $business, $user, $text, $type, $locale, $active, $source) {
            $city = $business->primaryLocation()->withoutGlobalScopes()->where('organization_id', $business->organization_id)->value('city');
            $query->forceFill([
                'organization_id' => $business->organization_id,
                'business_id' => $business->getKey(),
                'query_text' => trim($text),
                'query_type' => $type,
                'is_branded' => $type->isBranded(),
                'locale' => in_array($locale, ['he', 'en'], true) ? $locale : 'he',
                'country_code' => 'IL',
                'location_context' => $city ? mb_substr((string) $city, 0, 120) : null,
                'version' => 1,
                'is_active' => $active,
                'source' => $source,
                'created_by' => $user->getKey(),
            ])->save();

            return $query;
        });
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(preg_replace('/[\x{0591}-\x{05C7}]/u', '', $text) ?? $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
