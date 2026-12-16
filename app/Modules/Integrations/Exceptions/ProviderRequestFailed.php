<?php

namespace App\Modules\Integrations\Exceptions;

use RuntimeException;

/**
 * Non-retryable provider failure (4xx other than 429, invalid response). The message is a short
 * machine-readable code only: never the provider's body, URL, headers or credentials.
 */
class ProviderRequestFailed extends RuntimeException
{
    public function __construct(public readonly string $provider, public readonly string $errorCode, public readonly ?int $httpStatus = null)
    {
        parent::__construct("Provider [{$provider}] request failed: {$errorCode}");
    }
}
