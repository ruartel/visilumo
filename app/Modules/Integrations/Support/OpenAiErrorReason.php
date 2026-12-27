<?php

namespace App\Modules\Integrations\Support;

use App\Modules\Integrations\Contracts\ProviderErrorReason;
use Illuminate\Http\Client\Response;

/**
 * Setup problems the OpenAI API reports in error.code, or in error.type for billing errors.
 * Values: https://developers.openai.com/api/docs/guides/error-codes (checked 2026-12-27).
 * Only these known codes are kept; the rest of the error body is dropped because it can echo request data.
 */
enum OpenAiErrorReason: string implements ProviderErrorReason
{
    case CreditExhausted = 'credit_balance_exhausted';
    case OrganizationSpendLimit = 'organization_spend_limit_exceeded';
    case ProjectSpendLimit = 'project_spend_limit_exceeded';
    case KeySpendLimit = 'api_key_spend_limit_exceeded';
    case OrganizationUsageLimit = 'organization_usage_limit_exceeded';
    case InsufficientQuota = 'insufficient_quota';
    case ModelNotFound = 'model_not_found';
    case UnsupportedParameter = 'unsupported_parameter';
    case InvalidSchema = 'invalid_json_schema';
    case ContextTooLong = 'context_length_exceeded';

    public static function fromResponse(Response $response): ?self
    {
        $body = $response->json();
        $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];

        foreach (['code', 'type'] as $key) {
            $value = $error[$key] ?? null;
            if (is_string($value) && ($known = self::tryFrom($value))) {
                return $known;
            }
        }

        return null;
    }

    public function hint(): string
    {
        return match ($this) {
            self::CreditExhausted, self::InsufficientQuota => 'The OpenAI API account has no credit left. Add credit in the OpenAI platform billing settings (a ChatGPT subscription does not include API credit).',
            self::OrganizationSpendLimit, self::ProjectSpendLimit, self::KeySpendLimit, self::OrganizationUsageLimit => 'A spend or usage limit set on the OpenAI account, project or key was reached. Check the limits in the OpenAI platform.',
            self::ModelNotFound => 'This OpenAI project cannot use the model. Check the model name and the project\'s allowed models.',
            self::UnsupportedParameter => 'The model rejected a request parameter. If the route sets a temperature, turn off "supports temperature" for this model in AI models & prices.',
            self::InvalidSchema => 'OpenAI rejected the output schema. This is a Visilumo bug: report it.',
            self::ContextTooLong => 'The request is longer than the model allows. Lower the route\'s max input tokens or use another model.',
        };
    }

    public function isRetryable(): bool
    {
        return false;
    }
}
