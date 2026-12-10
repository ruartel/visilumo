<?php

namespace App\Modules\Integrations\Exceptions;

use RuntimeException;

/** Raised before an outbound paid API call when the kill switch is on or a budget is exhausted. */
class ApiCallBlocked extends RuntimeException
{
    public static function killSwitch(): self
    {
        return new self('External API calls are disabled by the emergency kill switch.');
    }

    public static function budgetExceeded(string $provider): self
    {
        return new self("Daily API budget exhausted for provider [{$provider}].");
    }

    public static function providerDisabled(string $provider): self
    {
        return new self("Provider [{$provider}] is disabled.");
    }
}
