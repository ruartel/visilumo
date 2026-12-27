<?php

namespace App\Modules\Integrations\Exceptions;

use App\Modules\Integrations\Contracts\ProviderErrorReason;
use RuntimeException;

/**
 * Non-retryable provider failure (4xx other than 429, invalid response). The message is a short
 * machine-readable code only: never the provider's body, URL, headers or credentials.
 */
class ProviderRequestFailed extends RuntimeException
{
    public function __construct(public readonly string $provider, public readonly string $errorCode, public readonly ?int $httpStatus = null, public readonly ?ProviderErrorReason $reason = null)
    {
        parent::__construct("Provider [{$provider}] request failed: ".$this->detailedCode());
    }

    /** Error code plus the known provider reason, e.g. "http_403:SERVICE_DISABLED". For logs and admin screens. */
    public function detailedCode(): string
    {
        return $this->reason ? $this->errorCode.':'.$this->reason->value : $this->errorCode;
    }
}
