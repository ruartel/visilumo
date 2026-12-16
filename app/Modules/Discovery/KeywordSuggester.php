<?php

namespace App\Modules\Discovery;

use App\Models\Business;
use App\Modules\Discovery\Support\Normalizer;

/**
 * Deterministic keyword suggestions from templates (no AI, no API calls).
 * Terms = category + main services; places = city + service areas.
 * Same input always yields the same ordered list.
 */
class KeywordSuggester
{
    /** @var array<string, list<string>> {term} and {place} placeholders; templates without {place} are place-independent. */
    public const TEMPLATES = [
        'he' => ['{term} ב{place}', '{term} {place}', '{term} מומלץ ב{place}', '{term} קרוב אליי'],
        'en' => ['{term} in {place}', '{term} {place}', 'best {term} in {place}', '{term} near me'],
    ];

    public const MAX_TERMS = 4;

    public const MAX_PLACES = 3;

    /** @return list<string> */
    public function suggest(Business $business, ?string $city = null, int $max = 15): array
    {
        $locale = array_key_exists($business->locale, self::TEMPLATES) ? $business->locale : 'he';

        $terms = Normalizer::list(array_merge([(string) $business->category], $business->services ?? []), self::MAX_TERMS);
        $places = Normalizer::list(array_merge([(string) $city], $business->service_areas ?? []), self::MAX_PLACES);

        // One group per term, then round-robin across groups so truncation keeps variety.
        $groups = [];
        foreach ($terms as $term) {
            $group = [];
            foreach (self::TEMPLATES[$locale] as $template) {
                if (! str_contains($template, '{place}')) {
                    $group[] = str_replace('{term}', $term, $template);

                    continue;
                }
                foreach ($places as $place) {
                    $group[] = str_replace(['{term}', '{place}'], [$term, $place], $template);
                }
            }
            $groups[] = $group;
        }

        // Brand query first: people searching for the business by name.
        $ordered = [$business->name];
        for ($i = 0, $longest = max(array_map('count', $groups) ?: [0]); $i < $longest; $i++) {
            foreach ($groups as $group) {
                if (isset($group[$i])) {
                    $ordered[] = $group[$i];
                }
            }
        }

        $unique = [];
        foreach ($ordered as $keyword) {
            $keyword = Normalizer::keyword($keyword);
            if (mb_strlen($keyword) >= 2 && mb_strlen($keyword) <= 120 && ! in_array($keyword, $unique, true)) {
                $unique[] = $keyword;
            }
            if (count($unique) >= $max) {
                break;
            }
        }

        return $unique;
    }
}
