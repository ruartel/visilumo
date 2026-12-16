<?php

namespace App\Modules\Integrations\Support;

use App\Models\ApiUsageLog;

/** Records one provider call (real or fake) with attribution from the current UsageContext. Never pass secrets. */
class ApiUsageRecorder
{
    public function __construct(private readonly UsageContext $context) {}

    /** @param array<string, mixed> $attributes Explicit attributes win over the current UsageContext. */
    public function record(string $provider, string $operation, array $attributes = []): ApiUsageLog
    {
        $attributes = array_filter($attributes, fn ($v) => $v !== null) + $this->context->attributes() + $this->context->aiAttributes();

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
