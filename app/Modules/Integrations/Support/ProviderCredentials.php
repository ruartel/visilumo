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
        $value = self::clean($stored) ?: self::clean(config("visilumo.credentials.{$provider}.{$key}"));

        if ($value === '') {
            throw ProviderNotConfigured::missingCredentials($provider);
        }

        return $value;
    }

    /**
     * Removes what copy and paste adds around a credential: spaces, line breaks and invisible characters (no-break
     * space, zero-width and text-direction marks, common when copying next to Hebrew). Providers reject a key that has them.
     */
    public static function clean(mixed $value): string
    {
        return is_string($value) ? (preg_replace('/^[\s\p{Z}\p{C}]+|[\s\p{Z}\p{C}]+$/u', '', $value) ?? trim($value)) : '';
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
