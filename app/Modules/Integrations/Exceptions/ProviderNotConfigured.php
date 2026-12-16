<?php

namespace App\Modules\Integrations\Exceptions;

use RuntimeException;

/** A real driver is selected but its credentials are missing. Nothing was sent. */
class ProviderNotConfigured extends RuntimeException
{
    public static function missingCredentials(string $provider): self
    {
        return new self("Provider [{$provider}] has no credentials configured.");
    }
}
