<?php

namespace App\Modules\Integrations\Providers;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\PerformanceProviderInterface;
use App\Modules\Integrations\Data\PerformanceResult;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Http\ProviderCall;
use App\Modules\Integrations\Http\ProviderHttpClient;
use App\Modules\Integrations\Support\ProviderCredentials;
use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;
use DateTimeImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Google PageSpeed Insights API v5 (pagespeedapi.runpagespeed).
 *
 * Based on the official reference (verified 2026-12-13): GET .../pagespeedonline/v5/runPagespeed with url,
 * strategy (MOBILE|DESKTOP), repeated category (PERFORMANCE, ACCESSIBILITY, BEST_PRACTICES, SEO) and locale; the API key
 * is sent in the X-Goog-Api-Key header (Google Cloud API key docs) instead of the documented key= query parameter.
 * lighthouseResult.categories.*.score is 0..1. Lab metrics are read from lighthouseResult.audits[*].numericValue
 * (Lighthouse result format); field data from loadingExperience.metrics (CrUX). Lab and field data stay separate.
 */
class PageSpeedPerformanceProvider implements PerformanceProviderInterface
{
    private const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    private const CATEGORIES = ['PERFORMANCE', 'ACCESSIBILITY', 'BEST_PRACTICES', 'SEO'];

    /** Lighthouse audit id => our metric key. */
    private const LAB_AUDITS = [
        'largest-contentful-paint' => 'lcp_ms',
        'first-contentful-paint' => 'fcp_ms',
        'cumulative-layout-shift' => 'cls',
        'total-blocking-time' => 'tbt_ms',
        'speed-index' => 'speed_index_ms',
        'interactive' => 'tti_ms',
    ];

    /** CrUX metric => our metric key. CLS percentiles are reported multiplied by 100 by the API. */
    private const FIELD_METRICS = [
        'LARGEST_CONTENTFUL_PAINT_MS' => 'lcp_ms',
        'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'cls_x100',
        'INTERACTION_TO_NEXT_PAINT' => 'inp_ms',
        'FIRST_CONTENTFUL_PAINT_MS' => 'fcp_ms',
        'EXPERIMENTAL_TIME_TO_FIRST_BYTE' => 'ttfb_ms',
    ];

    public function __construct(
        private readonly ProviderHttpClient $http,
        private readonly ProviderCredentials $credentials,
        private readonly UrlSafetyValidator $urls,
    ) {}

    public function key(): string
    {
        return 'google_pagespeed';
    }

    public function analyze(string $url, string $strategy = 'mobile', string $locale = 'he'): PerformanceResult
    {
        if ($error = $this->urls->validate($url)) {
            throw new UnsafeUrlException($error);
        }
        $strategy = $strategy === 'desktop' ? 'desktop' : 'mobile';
        $apiKey = $this->credentials->get($this->key(), 'api_key');

        $query = http_build_query(['url' => $url, 'strategy' => strtoupper($strategy), 'locale' => $locale], '', '&', PHP_QUERY_RFC3986);
        foreach (self::CATEGORIES as $category) {
            $query .= '&category='.$category;
        }

        $data = $this->http->call(
            new ProviderCall($this->key(), 'performance.audit', ['url' => $url, 'strategy' => $strategy, 'locale' => $locale], $strategy),
            // The key goes in the X-Goog-Api-Key header (supported by Google APIs) so it never appears in URLs or logs.
            fn (PendingRequest $client) => $client->withHeaders(['X-Goog-Api-Key' => $apiKey])->get(self::ENDPOINT.'?'.$query),
            fn (Response $response) => $this->normalize($response->json()),
        );

        return new PerformanceResult(
            url: $url,
            strategy: $strategy,
            provider: $this->key(),
            provenance: DataProvenance::Verified,
            performanceScore: $data['scores']['performance'],
            accessibilityScore: $data['scores']['accessibility'],
            bestPracticesScore: $data['scores']['best-practices'],
            seoScore: $data['scores']['seo'],
            labMetrics: $data['lab'],
            fieldMetrics: $data['field'],
            fieldScope: $data['field_scope'],
            fieldOverallCategory: $data['field_overall'],
            finalUrl: $data['final_url'],
            lighthouseVersion: $data['lighthouse_version'],
            analyzedAt: $this->date($data['analyzed_at']),
        );
    }

    /**
     * @param  mixed  $json
     * @return array<string, mixed>
     */
    private function normalize($json): array
    {
        if (! is_array($json) || ! is_array($json['lighthouseResult'] ?? null)) {
            throw new ProviderRequestFailed($this->key(), 'invalid_response');
        }
        $lhr = $json['lighthouseResult'];

        $scores = [];
        foreach (['performance', 'accessibility', 'best-practices', 'seo'] as $id) {
            $score = $lhr['categories'][$id]['score'] ?? null;
            $scores[$id] = is_numeric($score) ? (int) round(((float) $score) * 100) : null;
        }

        $lab = [];
        foreach (self::LAB_AUDITS as $audit => $key) {
            $value = $lhr['audits'][$audit]['numericValue'] ?? null;
            $lab[$key] = is_numeric($value) ? ($key === 'cls' ? round((float) $value, 3) : (int) round((float) $value)) : null;
        }

        // Prefer URL-level field data; fall back to origin data and say so.
        $field = null;
        $scope = null;
        $overall = null;
        foreach (['loadingExperience', 'originLoadingExperience'] as $source) {
            $experience = $json[$source] ?? null;
            if (! is_array($experience) || empty($experience['metrics']) || ! is_array($experience['metrics'])) {
                continue;
            }
            $field = [];
            foreach (self::FIELD_METRICS as $metric => $key) {
                if (isset($experience['metrics'][$metric]) && is_array($experience['metrics'][$metric])) {
                    $m = $experience['metrics'][$metric];
                    $field[$key] = [
                        'percentile' => is_numeric($m['percentile'] ?? null) ? $m['percentile'] + 0 : null,
                        'category' => is_string($m['category'] ?? null) ? $m['category'] : null,
                    ];
                }
            }
            $scope = ($source === 'originLoadingExperience' || ! empty($experience['origin_fallback'])) ? 'origin' : 'url';
            $overall = is_string($experience['overall_category'] ?? null) ? $experience['overall_category'] : null;
            break;
        }

        return [
            'scores' => $scores,
            'lab' => $lab,
            'field' => $field ?: null,
            'field_scope' => $field ? $scope : null,
            'field_overall' => $field ? $overall : null,
            'final_url' => is_string($lhr['finalUrl'] ?? null) ? $lhr['finalUrl'] : (is_string($lhr['finalDisplayedUrl'] ?? null) ? $lhr['finalDisplayedUrl'] : null),
            'lighthouse_version' => is_string($lhr['lighthouseVersion'] ?? null) ? mb_substr($lhr['lighthouseVersion'], 0, 16) : null,
            'analyzed_at' => $json['analysisUTCTimestamp'] ?? ($lhr['fetchTime'] ?? null),
        ];
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        try {
            return is_string($value) ? new DateTimeImmutable($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
