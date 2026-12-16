<?php

namespace App\Modules\Geo;

use App\Enums\MentionType;
use App\Models\GeoMention;
use App\Models\GeoResponse;
use App\Models\GeoRun;
use App\Models\GeoScore;
use Illuminate\Support\Collection;

/**
 * AI Visibility Score (method geo-v1, see docs/GEO_SCORING.md). Separate from the Digital Visibility Score.
 *
 * Observation = one completed answer to one non-branded question from one provider (one sample).
 *  mention_rate         = observations mentioning the business (confidence >= 60) / observations
 *  recommendation_rate  = observations where the business mention is a recommendation / observations
 *  competitor_mention_rate = observations mentioning at least one known competitor / observations
 *  citation_rate        = observations citing the business website / observations
 *  ai_visibility_score  = round(0.5 x mention + 0.3 x recommendation + 0.2 x citation)
 * Branded questions are measured separately (branded_mention_rate) and never inflate the score. Failed
 * requests are excluded and counted. Fewer than min_observations valid observations = insufficient data:
 * headline numbers stay empty instead of showing a misleading percentage.
 */
class GeoScoreCalculator
{
    public const WEIGHTS = ['mention' => 0.5, 'recommendation' => 0.3, 'citation' => 0.2];

    public function calculate(GeoRun $run): GeoScore
    {
        $orgId = (int) $run->organization_id;
        $responses = GeoResponse::withoutGlobalScopes()->where('organization_id', $orgId)->where('geo_run_id', $run->getKey())->get();
        $mentions = GeoMention::withoutGlobalScopes()->where('organization_id', $orgId)->whereIn('geo_response_id', $responses->pluck('id'))->get()->groupBy('geo_response_id');

        $completed = $responses->where('status', 'completed');
        $valid = $completed->where('is_branded', false);
        $branded = $completed->where('is_branded', true);
        $failed = $responses->whereNotIn('status', ['completed', 'pending'])->count();

        $flags = fn (GeoResponse $r) => $this->flags($mentions->get($r->getKey(), collect()));
        $rate = fn ($set, string $key) => $set->count() === 0 ? null : (int) round(100 * $set->filter(fn ($r) => $flags($r)[$key])->count() / $set->count());

        $minObs = (int) config('visilumo.ai.geo.min_observations', 5);
        $enough = $valid->count() >= $minObs;
        $mention = $rate($valid, 'business');
        $recommendation = $rate($valid, 'recommended');
        $competitor = $rate($valid, 'competitor');
        $citation = $rate($valid, 'cited');
        $score = $enough
            ? (int) round(self::WEIGHTS['mention'] * $mention + self::WEIGHTS['recommendation'] * $recommendation + self::WEIGHTS['citation'] * $citation)
            : null;

        $byProvider = [];
        foreach ($valid->groupBy('provider') as $provider => $set) {
            $byProvider[$provider] = ['observations' => $set->count(), 'mention_rate' => $rate($set, 'business'), 'recommendation_rate' => $rate($set, 'recommended'), 'citation_rate' => $rate($set, 'cited')];
        }
        $byQuery = [];
        foreach ($completed->groupBy('geo_query_id') as $queryId => $set) {
            $first = $set->first();
            $byQuery[(string) $queryId] = ['text' => $first->query_text, 'type' => $first->query_type, 'branded' => (bool) $first->is_branded,
                'observations' => $set->count(), 'mention_rate' => $rate($set, 'business'), 'recommendation_rate' => $rate($set, 'recommended')];
        }
        $competitors = [];
        foreach ($valid as $r) {
            foreach ($mentions->get($r->getKey(), collect())->where('entity_type', 'competitor')->where('confidence', '>=', AiMentionDetectionService::MIN_CONFIDENT)->unique('competitor_id') as $m) {
                $key = (string) $m->competitor_id;
                $competitors[$key] ??= ['name' => $m->entity_name, 'mentions' => 0];
                $competitors[$key]['mentions']++;
            }
        }
        foreach ($competitors as $key => $c) {
            $competitors[$key]['rate'] = $valid->count() ? (int) round(100 * $c['mentions'] / $valid->count()) : null;
        }

        $plannedGeneric = max(1, $responses->where('is_branded', false)->count());

        $row = GeoScore::withoutGlobalScopes()->where('organization_id', $orgId)->where('geo_run_id', $run->getKey())->first() ?? new GeoScore;
        $row->forceFill([
                'geo_run_id' => $run->getKey(),
                'organization_id' => $orgId,
                'business_id' => $run->business_id,
                'version' => (string) config('visilumo.ai.geo.method_version', 'geo-v1'),
                'comparability_key' => $run->comparability_key,
                'status' => $enough ? 'ok' : 'insufficient_data',
                'ai_visibility_score' => $score,
                'mention_rate' => $enough ? $mention : null,
                'recommendation_rate' => $enough ? $recommendation : null,
                'competitor_mention_rate' => $enough ? $competitor : null,
                'citation_rate' => $enough ? $citation : null,
                'branded_mention_rate' => $rate($branded, 'business'),
                'valid_observations' => $valid->count(),
                'branded_observations' => $branded->count(),
                'failed_observations' => $failed,
                'data_coverage' => (int) round(100 * $valid->count() / $plannedGeneric),
                'by_provider' => $byProvider,
                'by_query' => $byQuery,
                'competitors' => $competitors,
                'computed_at' => now(),
        ])->save();

        return $row;
    }

    /**
     * @param  Collection<int, GeoMention>  $mentions
     * @return array{business: bool, recommended: bool, competitor: bool, cited: bool}
     */
    private function flags($mentions): array
    {
        $own = $mentions->where('entity_type', 'business')->where('confidence', '>=', AiMentionDetectionService::MIN_CONFIDENT);

        return [
            'business' => $own->isNotEmpty(),
            'recommended' => $own->contains(fn ($m) => $m->mention_type === MentionType::Recommendation),
            'competitor' => $mentions->where('entity_type', 'competitor')->where('confidence', '>=', AiMentionDetectionService::MIN_CONFIDENT)->isNotEmpty(),
            'cited' => $mentions->where('entity_type', 'business')->whereNotNull('citation_url')->isNotEmpty(),
        ];
    }
}
