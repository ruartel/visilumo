<?php

namespace App\Modules\Integrations\Support;

use App\Modules\Integrations\Contracts\ProviderErrorReason;
use Illuminate\Http\Client\Response;

/** Finds the allowlisted reason in a provider error response, and reads it back from a stored error code. */
class ProviderErrorReasons
{
    public static function fromResponse(string $provider, Response $response): ?ProviderErrorReason
    {
        return $provider === 'openai' ? OpenAiErrorReason::fromResponse($response) : GoogleErrorReason::fromResponse($response);
    }

    /** Reads the reason back from a stored error such as "http_403:SERVICE_DISABLED" or "provider_error:http_404:model_not_found". */
    public static function fromStoredError(?string $error): ?ProviderErrorReason
    {
        $code = (string) str($error ?? '')->afterLast(':');

        return GoogleErrorReason::tryFrom($code) ?? OpenAiErrorReason::tryFrom($code);
    }
}
