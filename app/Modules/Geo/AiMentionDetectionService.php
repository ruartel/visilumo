<?php

namespace App\Modules\Geo;

use App\Enums\AiTaskType;
use App\Enums\CompetitorStatus;
use App\Enums\MentionType;
use App\Models\Business;
use App\Models\Competitor;
use App\Models\GeoMention;
use App\Models\GeoResponse;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Support\SafeLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finds the business and its known competitors in an AI answer. Deterministic first: exact name, aliases,
 * website domain in the text, and domains of cited URLs. Short or generic names are only "ambiguous" with low
 * confidence. Mention type comes from cue words around the match. Order of appearance is stored, but it is
 * never presented as a ranking. Optional AI extraction of unknown businesses is off by default (extra cost).
 */
class AiMentionDetectionService
{
    public const MIN_CONFIDENT = 60;

    private const NEGATIVE = ['לא מומלץ', 'להימנע', 'תלונות', 'גרוע', 'בעייתי', 'ביקורות שליליות', 'avoid', 'not recommended', 'complaints', 'poor', 'bad reviews', 'negative reviews', 'scam'];

    private const COMPARISON = ['לעומת', 'בהשוואה', 'בניגוד', 'יקר יותר', 'זול יותר', ' vs ', 'versus', 'compared', 'cheaper than', 'more expensive than'];

    private const RECOMMEND = ['מומלץ', 'מומלצים', 'מומלצת', 'הכי טוב', 'הטוב ביותר', 'כדאי', 'מוניטין טוב', 'recommend', 'best', 'top', 'great option', 'highly rated', 'well reviewed', 'good choice'];

    private const GENERIC = ['מרפאה', 'מרפאת', 'קליניקה', 'מרכז', 'סטודיו', 'חנות', 'משרד', 'עסק', 'שירות', 'שירותי', 'clinic', 'center', 'centre', 'studio', 'shop', 'store', 'office', 'services', 'service', 'the', 'and'];

    public function __construct(private readonly AiManager $ai) {}

    /** Replaces the mentions of one response. Returns the number stored. */
    public function detect(GeoResponse $response): int
    {
        $business = Business::withoutGlobalScopes()->where('organization_id', $response->organization_id)
            ->findOrFail($response->run()->withoutGlobalScopes()->where('organization_id', $response->organization_id)->value('business_id'));
        $competitors = Competitor::withoutGlobalScopes()->where('organization_id', $business->organization_id)->where('business_id', $business->getKey())
            ->where('status', CompetitorStatus::Active->value)->get();

        $text = (string) $response->response_text;
        $citations = (array) $response->citations;
        $found = [];

        $entities = [['type' => 'business', 'id' => null, 'name' => $business->name, 'aliases' => (array) $business->alternative_names, 'domain' => $business->domain()]];
        foreach ($competitors as $c) {
            $entities[] = ['type' => 'competitor', 'id' => $c->getKey(), 'name' => $c->name, 'aliases' => [], 'domain' => $c->domain];
        }
        foreach ($entities as $entity) {
            if ($match = $this->match($entity, $text, $citations)) {
                $found[] = $match;
            }
        }

        if (config('visilumo.ai.geo.ai_mention_extraction') && $text !== '') {
            $found = array_merge($found, $this->extractUnknown($response, $business, $text, $found));
        }

        usort($found, fn ($a, $b) => ($a['position'] ?? PHP_INT_MAX) <=> ($b['position'] ?? PHP_INT_MAX));

        return DB::transaction(function () use ($response, $business, $found) {
            GeoMention::withoutGlobalScopes()->where('organization_id', $response->organization_id)->where('geo_response_id', $response->getKey())->delete();
            $order = 0;
            foreach ($found as $m) {
                $mention = new GeoMention;
                $mention->forceFill([
                    'organization_id' => $response->organization_id,
                    'geo_response_id' => $response->getKey(),
                    'business_id' => $business->getKey(),
                    'entity_type' => $m['type'],
                    'competitor_id' => $m['id'],
                    'entity_name' => mb_substr($m['name'], 0, 200),
                    'match_method' => $m['method'],
                    'confidence' => $m['confidence'],
                    'mention_type' => $m['mention_type'],
                    'excerpt' => $m['excerpt'] !== null ? mb_substr($m['excerpt'], 0, 500) : null,
                    'citation_url' => $m['citation_url'],
                    'order_in_response' => $m['position'] !== null ? ++$order : null,
                ])->save();
            }

            return count($found);
        });
    }

    /**
     * @param  array{type: string, id: int|null, name: string, aliases: array<int, mixed>, domain: string|null}  $entity
     * @param  array<int, mixed>  $citations
     * @return array<string, mixed>|null
     */
    public function match(array $entity, string $text, array $citations): ?array
    {
        $normText = ' '.$this->normalize($text).' ';
        $candidates = [['name' => (string) $entity['name'], 'method' => 'exact_name', 'confidence' => 95]];
        foreach ($entity['aliases'] as $alias) {
            if (is_string($alias) && trim($alias) !== '') {
                $candidates[] = ['name' => $alias, 'method' => 'alias', 'confidence' => 85];
            }
        }

        foreach ($candidates as $candidate) {
            $needle = $this->normalize($candidate['name']);
            if (mb_strlen($needle) < 2) {
                continue;
            }
            if (! preg_match('/(?:^|\s)[הבלומשכ]?'.preg_quote($needle, '/').'(?=\s|$)/u', $normText)) {
                continue;
            }
            $ambiguous = $this->isGeneric($needle);
            $excerpt = $this->excerpt($text, $candidate['name']);

            return [
                'type' => $entity['type'], 'id' => $entity['id'], 'name' => $entity['name'],
                'method' => $candidate['method'],
                'confidence' => $ambiguous ? 40 : $candidate['confidence'],
                'mention_type' => $ambiguous ? MentionType::Ambiguous : $this->classify($excerpt ?? '', $text),
                'excerpt' => $excerpt,
                'citation_url' => $this->citationFor($entity['domain'], $citations),
                'position' => $this->position($text, $candidate['name']),
            ];
        }

        $domain = $entity['domain'] ? mb_strtolower((string) $entity['domain']) : null;
        if ($domain && str_contains(mb_strtolower($text), $domain)) {
            $excerpt = $this->excerpt($text, $domain);

            return [
                'type' => $entity['type'], 'id' => $entity['id'], 'name' => $entity['name'], 'method' => 'domain', 'confidence' => 90,
                'mention_type' => $this->classify($excerpt ?? '', $text), 'excerpt' => $excerpt,
                'citation_url' => $this->citationFor($domain, $citations), 'position' => $this->position($text, $domain),
            ];
        }

        if ($url = $this->citationFor($domain, $citations)) {
            return [
                'type' => $entity['type'], 'id' => $entity['id'], 'name' => $entity['name'], 'method' => 'citation_domain', 'confidence' => 80,
                'mention_type' => MentionType::Neutral, 'excerpt' => null, 'citation_url' => $url, 'position' => null,
            ];
        }

        return null;
    }

    public function classify(string $excerpt, string $fullText): MentionType
    {
        $e = ' '.mb_strtolower($excerpt).' ';
        foreach (self::NEGATIVE as $cue) {
            if (str_contains($e, $cue)) {
                return MentionType::Negative;
            }
        }
        foreach (self::COMPARISON as $cue) {
            if (str_contains($e, $cue)) {
                return MentionType::Comparison;
            }
        }
        foreach (self::RECOMMEND as $cue) {
            if (str_contains($e, $cue)) {
                return MentionType::Recommendation;
            }
        }
        // A numbered/bulleted item in an answer that is introduced as recommendations.
        $intro = mb_strtolower(mb_substr($fullText, 0, 200));
        $listItem = (bool) preg_match('/^\s*(\d+[.)]|[-*•])\s+/u', $excerpt);
        foreach (self::RECOMMEND as $cue) {
            if ($listItem && str_contains($intro, $cue)) {
                return MentionType::Recommendation;
            }
        }

        return MentionType::Neutral;
    }

    private function isGeneric(string $normalizedName): bool
    {
        $tokens = array_filter(explode(' ', $normalizedName));
        if (mb_strlen($normalizedName) < 4) {
            return true;
        }

        return array_diff($tokens, self::GENERIC) === [];
    }

    /** @param array<int, mixed> $citations */
    private function citationFor(?string $domain, array $citations): ?string
    {
        if (! $domain) {
            return null;
        }
        $domain = preg_replace('/^www\./', '', mb_strtolower($domain));
        foreach ($citations as $citation) {
            $url = is_array($citation) ? ($citation['url'] ?? null) : null;
            $host = SafeLink::host($url);
            if ($host && ($host === $domain || str_ends_with($host, '.'.$domain))) {
                return $url;
            }
        }

        return null;
    }

    private function excerpt(string $text, string $needle): ?string
    {
        $pos = mb_stripos($text, $needle);
        if ($pos === false) {
            return null;
        }
        $start = max(0, (int) mb_strrpos(mb_substr($text, 0, $pos), "\n"));
        $end = mb_strpos($text, "\n", $pos);
        $line = trim(mb_substr($text, $start, ($end === false ? mb_strlen($text) : $end) - $start));

        return mb_substr($line, 0, 300);
    }

    private function position(string $text, string $needle): ?int
    {
        $pos = mb_stripos($text, $needle);

        return $pos === false ? null : $pos;
    }

    /**
     * @param  list<array<string, mixed>>  $known
     * @return list<array<string, mixed>>
     */
    private function extractUnknown(GeoResponse $response, Business $business, string $text, array $known): array
    {
        try {
            $result = $this->ai->run(new AiTaskRequest(
                task: AiTaskType::MentionExtraction,
                business: $business,
                untrusted: ['ai_answer' => mb_substr($text, 0, 6000)],
                locale: $response->locale,
            ));
        } catch (Throwable $e) {
            Log::info('GEO mention extraction skipped', ['response' => $response->getKey(), 'reason' => $e::class]);

            return [];
        }
        $knownNames = array_map(fn ($m) => $this->normalize($m['name']), $known);
        $out = [];
        foreach ((array) ($result->output['businesses'] ?? []) as $item) {
            $name = (string) $item['name'];
            if (in_array($this->normalize($name), $knownNames, true) || $this->normalize($name) === $this->normalize($business->name)) {
                continue;
            }
            // Only names that really appear in the answer (the model must not invent businesses).
            if (mb_stripos($text, $name) === false) {
                continue;
            }
            $out[] = [
                'type' => 'potential_competitor', 'id' => null, 'name' => $name, 'method' => 'ai_extraction', 'confidence' => 50,
                'mention_type' => MentionType::tryFrom((string) $item['mention_type']) ?? MentionType::Neutral,
                'excerpt' => $this->excerpt($text, $name), 'citation_url' => null, 'position' => $this->position($text, $name),
            ];
        }

        return $out;
    }

    public function normalize(string $text): string
    {
        $text = mb_strtolower(preg_replace('/[\x{0591}-\x{05C7}]/u', '', $text) ?? $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
