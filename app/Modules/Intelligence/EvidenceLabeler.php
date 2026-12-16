<?php

namespace App\Modules\Intelligence;

use Illuminate\Support\Facades\Lang;

/** Human-readable labels for evidence metrics, in the current locale. */
class EvidenceLabeler
{
    public function metric(string $metric): string
    {
        if (str_starts_with($metric, 'check.')) {
            $key = 'website.checks.'.substr($metric, 6);
            if (Lang::has($key)) {
                return __($key);
            }
        }
        $key = 'ai.metrics.'.str_replace('.', '_', $metric);

        return Lang::has($key) ? __($key) : $metric;
    }
}
