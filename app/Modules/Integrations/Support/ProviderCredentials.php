<?php

namespace App\Modules\Integrations\Support;

use App\Models\ProviderSetting;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;

/** Reads provider credentials: encrypted admin-panel values first, then config/.env. Never log the result. */
class ProviderCredentials
{
    /** @throws ProviderNotConfigured */
    public function get(string $provider, string $key): string
    {
        $stored = ProviderSetting::query()->where('provider', $provider)->first()?->credentials[$key] ?? null;
        $value = $stored ?: config("visilumo.credentials.{$provider}.{$key}");

        if (! is_string($value) || $value === '') {
            throw ProviderNotConfigured::missingCredentials($provider);
        }

        return $value;
    }

    public function has(string $provider, string $key): bool
    {
        try {
            $this->get($provider, $key);

            return true;
        } catch (ProviderNotConfigured) {
            return false;
        }
    }
}
