<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\PerformanceProviderInterface;
use App\Modules\Integrations\Data\PerformanceResult;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;
use DateTimeImmutable;

/** Deterministic, offline PageSpeed-like results. Field data is absent for most URLs, as for real small sites. */
class FakePerformanceProvider implements PerformanceProviderInterface
{
    public function __construct(
        private readonly ApiUsageRecorder $usage,
        private readonly UrlSafetyValidator $urls,
    ) {}

    public function key(): string
    {
        return 'fake_performance';
    }

    public function analyze(string $url, string $strategy = 'mobile', string $locale = 'he'): PerformanceResult
    {
        if ($error = $this->urls->validate($url)) {
            throw new UnsafeUrlException($error);
        }

        $this->usage->record('fake', 'performance.audit');
        $seed = crc32($url.$strategy);
        $mobile = $strategy === 'mobile';

        $field = $seed % 5 === 0 ? [
            'lcp_ms' => ['percentile' => 2000 + $seed % 2500, 'category' => $seed % 2 ? 'AVERAGE' : 'FAST'],
            'cls_x100' => ['percentile' => $seed % 30, 'category' => 'FAST'],
            'inp_ms' => ['percentile' => 120 + $seed % 300, 'category' => 'AVERAGE'],
        ] : null;

        return new PerformanceResult(
            url: $url,
            strategy: $strategy,
            provider: $this->key(),
            provenance: DataProvenance::Simulated,
            performanceScore: ($mobile ? 35 : 60) + $seed % 40,
            accessibilityScore: 60 + $seed % 40,
            bestPracticesScore: 65 + $seed % 35,
            seoScore: 60 + $seed % 40,
            labMetrics: [
                'lcp_ms' => ($mobile ? 2500 : 1200) + $seed % 3000,
                'fcp_ms' => ($mobile ? 1500 : 700) + $seed % 1500,
                'cls' => round(($seed % 30) / 100, 3),
                'tbt_ms' => $seed % 800,
                'speed_index_ms' => ($mobile ? 3000 : 1500) + $seed % 3000,
                'tti_ms' => ($mobile ? 4000 : 2000) + $seed % 4000,
            ],
            fieldMetrics: $field,
            fieldScope: $field ? 'origin' : null,
            fieldOverallCategory: $field ? 'AVERAGE' : null,
            finalUrl: $url,
            lighthouseVersion: 'simulated',
            analyzedAt: new DateTimeImmutable,
        );
    }
}
