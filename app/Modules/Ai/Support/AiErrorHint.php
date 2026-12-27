<?php

namespace App\Modules\Ai\Support;

use App\Modules\Integrations\Support\ProviderErrorReasons;

/** Explains a stored AI error code ("provider_unavailable:paid_apis_disabled") to the super admin (English only, like the panel). */
class AiErrorHint
{
    public static function for(?string $error): ?string
    {
        if ($error === null || $error === '') {
            return null;
        }
        if ($reason = ProviderErrorReasons::fromStoredError($error)) {
            return $reason->hint();
        }

        return match ((string) str($error)->after(':')) {
            'paid_apis_disabled' => 'Not sent. Set VISILUMO_PAID_APIS_ENABLED=true in .env, then run php artisan optimize and php artisan queue:restart.',
            'provider_disabled' => 'Not sent. Create or enable this provider in API providers.',
            'model_disabled' => 'Not sent. Enable this model in AI models & prices.',
            'api_kill_switch' => 'Not sent. The API kill switch is active (separate from the AI kill switch). Turn it off in the admin panel.',
            'not_configured' => 'Not sent. No API key is stored. Add it in API providers or in .env.',
            'cost_too_high' => 'Not sent. The estimated cost is above the cap per call. Raise the cap, or lower the route\'s max output tokens.',
            'budget_exceeded' => 'Not sent. A daily or monthly budget is used up. Check API budgets and the plan\'s AI budget.',
            'http_401' => 'The provider rejected the API key. A key saved under API providers is used instead of the one in .env.',
            'http_403' => 'The provider refused access. Check the key\'s permissions and the account.',
            'rate_limited' => 'The provider\'s rate limit was reached. Try again later or raise the limit in the provider account.',
            'local_rate_limit' => 'Visilumo\'s own limit of requests per minute for this provider was reached.',
            'connection_error' => 'No answer in time, or the server could not connect. Raise the route timeout if this repeats.',
            'truncated' => 'The model used all its output tokens before answering. Raise max output tokens on the route (reasoning models need much more).',
            'empty_answer' => 'The provider returned no text.',
            default => null,
        };
    }
}
