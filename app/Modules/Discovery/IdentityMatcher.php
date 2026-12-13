<?php

namespace App\Modules\Discovery;

use App\Models\Business;
use App\Modules\Discovery\Data\MatchResult;
use App\Modules\Discovery\Data\MatchSignal;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Data\BusinessProfile;

/**
 * Explainable identity matching between what the user told us and a provider listing.
 *
 * Signals (weights): name 45, phone 20, website domain 20, location 15.
 * Only signals the USER provided count toward the maximum; if the provider lacks a value the
 * signal scores 0 ("missing"), so listings are never rewarded for absent data.
 * A name-only comparison is capped at 60 because a name alone cannot confirm identity.
 * The result is advisory: callers must never select or merge a listing automatically.
 */
class IdentityMatcher
{
    public const WEIGHTS = ['name' => 45, 'phone' => 20, 'website' => 20, 'location' => 15];

    public const NAME_ONLY_CAP = 60;

    public function match(Business $business, BusinessProfile $profile, ?string $city = null, ?string $address = null): MatchResult
    {
        $signals = [];

        // Name: best similarity across the official and alternative names.
        $names = array_filter(array_merge([$business->name], $business->alternative_names ?? []));
        $similarity = 0.0;
        foreach ($names as $name) {
            $similarity = max($similarity, Normalizer::nameSimilarity($name, $profile->name));
        }
        $signals[] = $this->graded('name', $similarity, [[0.95, 1.0], [0.8, 0.8], [0.6, 0.5]]);

        // Phone: exact match after normalization.
        $userPhone = Normalizer::phone($business->phone, $business->country_code ?? 'IL');
        if ($userPhone !== null) {
            $providerPhone = Normalizer::phone($profile->phone, $business->country_code ?? 'IL');
            $signals[] = match (true) {
                $providerPhone === null => new MatchSignal('phone', self::WEIGHTS['phone'], 0, 'missing'),
                $providerPhone === $userPhone => new MatchSignal('phone', self::WEIGHTS['phone'], self::WEIGHTS['phone'], 'match'),
                default => new MatchSignal('phone', self::WEIGHTS['phone'], 0, 'mismatch'),
            };
        }

        // Website: same registrable host.
        $userDomain = Normalizer::domain($business->website_url);
        if ($userDomain !== null) {
            $providerDomain = Normalizer::domain($profile->websiteUrl);
            $signals[] = match (true) {
                $providerDomain === null => new MatchSignal('website', self::WEIGHTS['website'], 0, 'missing'),
                $providerDomain === $userDomain => new MatchSignal('website', self::WEIGHTS['website'], self::WEIGHTS['website'], 'match'),
                default => new MatchSignal('website', self::WEIGHTS['website'], 0, 'mismatch'),
            };
        }

        // Location: city (and street when both known) appear in the provider address.
        if ($city) {
            $providerAddress = Normalizer::name($profile->address);
            if ($providerAddress === '') {
                $signals[] = new MatchSignal('location', self::WEIGHTS['location'], 0, 'missing');
            } else {
                $cityHit = str_contains($providerAddress, Normalizer::name($city));
                $streetHit = $address && str_contains($providerAddress, Normalizer::name($address));
                $signals[] = match (true) {
                    $cityHit && ($streetHit || ! $address) => new MatchSignal('location', self::WEIGHTS['location'], self::WEIGHTS['location'], 'match'),
                    $cityHit => new MatchSignal('location', self::WEIGHTS['location'], (int) round(self::WEIGHTS['location'] * 0.6), 'partial'),
                    default => new MatchSignal('location', self::WEIGHTS['location'], 0, 'mismatch'),
                };
            }
        }

        $max = array_sum(array_map(fn (MatchSignal $s) => $s->weight, $signals));
        $earned = array_sum(array_map(fn (MatchSignal $s) => $s->points, $signals));
        $confidence = $max > 0 ? (int) round(100 * $earned / $max) : 0;

        $nameOnly = count($signals) === 1;
        if ($nameOnly) {
            $confidence = min($confidence, self::NAME_ONLY_CAP);
        }

        // A contradicting phone or website is strong evidence of a different business.
        foreach ($signals as $signal) {
            if ($signal->outcome === 'mismatch' && in_array($signal->key, ['phone', 'website'], true)) {
                $confidence = min($confidence, 79);
            }
        }

        return new MatchResult($confidence, self::band($confidence), $signals, $nameOnly);
    }

    public static function band(int $confidence): string
    {
        return match (true) {
            $confidence >= 80 => MatchResult::HIGH,
            $confidence >= 50 => MatchResult::MEDIUM,
            default => MatchResult::LOW,
        };
    }

    /**
     * Several plausible candidates with close scores: the UI must ask the user to choose carefully.
     *
     * @param  list<int>  $confidences  sorted descending
     */
    public static function isAmbiguous(array $confidences): bool
    {
        $plausible = array_values(array_filter($confidences, fn (int $c) => $c >= 50));

        return count($plausible) > 1 && ($plausible[0] - $plausible[1]) < 15;
    }

    /** @param list<array{0: float, 1: float}> $grades [threshold, share of weight], highest first */
    private function graded(string $key, float $value, array $grades): MatchSignal
    {
        $weight = self::WEIGHTS[$key];
        foreach ($grades as [$threshold, $share]) {
            if ($value >= $threshold) {
                return new MatchSignal($key, $weight, (int) round($weight * $share), $share >= 1.0 ? 'match' : 'partial');
            }
        }

        return new MatchSignal($key, $weight, 0, 'mismatch');
    }
}
