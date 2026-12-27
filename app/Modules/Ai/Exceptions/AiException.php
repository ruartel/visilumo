<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/**
 * Base for AI failures. Carries a short, customer-safe error code (never provider bodies or prompts).
 * Codes: kill_switch, feature_disabled, route_disabled, provider_unavailable, budget_exceeded,
 * cost_too_high, context_too_large, invalid_output, busy, insufficient_data, provider_error.
 * $detail narrows the code down for the super admin (e.g. paid_apis_disabled, http_401); customers never see it.
 */
class AiException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, ?string $message = null, public readonly ?string $detail = null)
    {
        parent::__construct($message ?? $errorCode);
    }

    /** "provider_unavailable:paid_apis_disabled": what is stored for the super admin (64-character columns). */
    public function detailedCode(): string
    {
        return mb_substr($this->detail === null ? $this->errorCode : $this->errorCode.':'.$this->detail, 0, 64);
    }

    public static function killSwitch(): self
    {
        return new self('kill_switch', 'AI is temporarily disabled.');
    }

    public static function featureDisabled(string $feature): self
    {
        return new self('feature_disabled', "AI feature [{$feature}] is disabled.");
    }

    public function userMessage(): string
    {
        return __('ai.errors.'.(in_array($this->errorCode, self::CODES, true) ? $this->errorCode : 'provider_error'));
    }

    public const CODES = [
        'kill_switch', 'feature_disabled', 'route_disabled', 'provider_unavailable', 'budget_exceeded', 'cost_too_high',
        'context_too_large', 'invalid_output', 'busy', 'insufficient_data', 'provider_error', 'quota_exceeded', 'no_scan', 'no_queries',
    ];
}
