<?php

namespace App\Modules\Integrations\Support;

use Illuminate\Http\Client\Response;

/**
 * Setup problems Google APIs report in error.details[].reason (google.rpc.ErrorInfo).
 * Values: https://github.com/googleapis/googleapis/blob/master/google/api/error_reason.proto (checked 2026-12-27).
 * Only these known codes are kept; the rest of the error body is dropped because it can echo request data.
 */
enum GoogleErrorReason: string
{
    case ServiceDisabled = 'SERVICE_DISABLED';
    case BillingDisabled = 'BILLING_DISABLED';
    case KeyInvalid = 'API_KEY_INVALID';
    case KeyServiceBlocked = 'API_KEY_SERVICE_BLOCKED';
    case KeyReferrerBlocked = 'API_KEY_HTTP_REFERRER_BLOCKED';
    case KeyIpBlocked = 'API_KEY_IP_ADDRESS_BLOCKED';
    case KeyAndroidBlocked = 'API_KEY_ANDROID_APP_BLOCKED';
    case KeyIosBlocked = 'API_KEY_IOS_APP_BLOCKED';
    case QuotaExceeded = 'RESOURCE_QUOTA_EXCEEDED';
    case ConsumerSuspended = 'CONSUMER_SUSPENDED';
    case ConsumerInvalid = 'CONSUMER_INVALID';
    /** Not in error_reason.proto; returned by places.googleapis.com (seen 2026-12-27) without naming a cause. */
    case AccessDenied = 'ACCESS_DENIED';

    public static function fromResponse(Response $response): ?self
    {
        $body = $response->json();
        $details = is_array($body) && is_array($body['error'] ?? null) ? ($body['error']['details'] ?? null) : null;

        foreach (is_array($details) ? $details : [] as $detail) {
            $reason = is_array($detail) ? ($detail['reason'] ?? null) : null;
            if (is_string($reason) && ($known = self::tryFrom($reason))) {
                return $known;
            }
        }

        return null;
    }

    /** Reads the reason back from a stored error such as "http_403:SERVICE_DISABLED". */
    public static function fromStoredError(?string $error): ?self
    {
        return self::tryFrom((string) str($error ?? '')->after(':'));
    }

    /** What the super admin should do (the admin panel is English only). */
    public function hint(): string
    {
        return match ($this) {
            self::ServiceDisabled => 'The API is not enabled in this Google Cloud project. Enable it in APIs & Services > Library.',
            self::BillingDisabled => 'Billing is not active for this Google Cloud project. Link a billing account.',
            self::KeyInvalid => 'The API key is not valid. A key saved under API providers is used instead of the one in .env.',
            self::KeyServiceBlocked => 'The key\'s API restrictions do not include this API. Add it to the key.',
            self::KeyReferrerBlocked => 'The key is restricted to websites. Server calls need an IP address restriction.',
            self::KeyIpBlocked => 'The key does not allow this server\'s IP address. Add the outgoing IP to the key.',
            self::KeyAndroidBlocked, self::KeyIosBlocked => 'The key is restricted to a mobile app. Server calls need an IP address restriction.',
            self::QuotaExceeded => 'The Google Cloud quota is used up. Check the quotas of this API.',
            self::ConsumerSuspended => 'Google suspended this project or key. Check the Google Cloud console.',
            self::ConsumerInvalid => 'The Google Cloud project of this key is not valid.',
            self::AccessDenied => 'Google refused this project access to the service and gave no specific cause. Check the project and billing account status in the Google Cloud console, or contact Google Maps Platform support.',
        };
    }
}
