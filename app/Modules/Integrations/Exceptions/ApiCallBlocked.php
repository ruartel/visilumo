<?php

namespace App\Modules\Integrations\Exceptions;

use RuntimeException;

/** Raised before an outbound paid API call when it is not allowed (kill switch, disabled, budget). */
class ApiCallBlocked extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'blocked')
    {
        parent::__construct($message);
    }

    public static function killSwitch(): self
    {
        return new self('External API calls are disabled by the emergency kill switch.', 'kill_switch');
    }

    public static function budgetExceeded(string $scope): self
    {
        return new self("API budget exhausted for [{$scope}].", 'budget_exceeded');
    }

    public static function providerDisabled(string $provider): self
    {
        return new self("Provider [{$provider}] is disabled.", 'provider_disabled');
    }

    public static function modelDisabled(string $provider, string $model): self
    {
        return new self("AI model [{$provider}:{$model}] is disabled.", 'model_disabled');
    }

    public static function paidApisDisabled(): self
    {
        return new self('Paid external APIs are not enabled (VISILUMO_PAID_APIS_ENABLED).', 'paid_apis_disabled');
    }
}
