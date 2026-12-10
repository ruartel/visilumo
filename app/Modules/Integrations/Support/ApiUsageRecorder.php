<?php

namespace App\Modules\Integrations\Support;

use App\Models\ApiUsageLog;

class ApiUsageRecorder
{
    /** @param array<string, mixed> $attributes */
    public function record(string $provider, string $operation, array $attributes = []): ApiUsageLog
    {
        return ApiUsageLog::create(array_merge([
            'provider' => $provider,
            'operation' => $operation,
            'units' => 1,
            'cost_micros' => 0,
            'cost_currency' => 'USD',
            'success' => true,
            'cached' => false,
        ], $attributes));
    }
}
