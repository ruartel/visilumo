<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\PerformanceResult;

/** Web performance measurement (e.g. Google PageSpeed Insights). */
interface PerformanceProviderInterface
{
    public function key(): string;

    /** @param 'mobile'|'desktop' $strategy */
    public function analyze(string $url, string $strategy = 'mobile', string $locale = 'he'): PerformanceResult;
}
