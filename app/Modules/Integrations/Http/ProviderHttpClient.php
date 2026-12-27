<?php

namespace App\Modules\Integrations\Http;

use App\Models\ProviderRequest;
use App\Modules\Integrations\Budget\ApiBudgetService;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\ApiCostGuard;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Integrations\Support\ProviderErrorReasons;
use App\Modules\Integrations\Support\ProviderPricing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * The only way real drivers talk to paid providers. For every call it:
 *  1. checks ApiCostGuard (kill switch, paid APIs enabled, provider enabled),
 *  2. applies the provider rate limit,
 *  3. returns a cached normalized response for an identical recent request when the provider allows caching,
 *  4. reserves budget atomically (ApiBudgetService),
 *  5. sends with timeouts and retries (connection errors, 429, 5xx) using exponential backoff,
 *     except a 429 that only the account owner can clear (no credit left),
 *  6. settles the reservation and records usage (cost, duration, status) without any secret or raw body.
 *
 * Errors are reduced to short codes (http_403, invalid_response, timeout): provider bodies can echo
 * request data and must never reach logs or customers. The only addition is an allowlisted ProviderErrorReason.
 */
class ProviderHttpClient
{
    public function __construct(
        private readonly ApiCostGuard $guard,
        private readonly ApiBudgetService $budgets,
        private readonly ApiUsageRecorder $usage,
        private readonly ProviderPricing $pricing,
    ) {}

    /**
     * @param  callable(PendingRequest): Response  $send  performs the request on a pre-configured client
     * @param  callable(Response): array<string, mixed>  $normalize  turns a successful response into a provider-neutral array;
     *                                                               throw ProviderRequestFailed('invalid_response') on unexpected schemas
     * @param  (callable(Response, array<string, mixed>): ?int)|null  $actualCost  micro-USD reported by the provider, or null
     * @return array<string, mixed> the normalized response
     *
     * @throws ApiCallBlocked
     * @throws TransientProviderError
     * @throws ProviderRequestFailed
     * @throws ProviderNotConfigured when credentials are missing (nothing was sent, nothing is charged)
     */
    public function call(ProviderCall $call, callable $send, callable $normalize, ?callable $actualCost = null): array
    {
        $this->guard->ensureAllowed($call->provider);

        $cacheMinutes = (int) config('visilumo.response_cache_minutes.'.$call->provider, 0);
        if ($cacheMinutes > 0 && ($cached = $this->cached($call)) !== null) {
            $this->usage->record($call->provider, $call->operation, [
                'cached' => true, 'cost_micros' => 0, 'request_type' => $call->requestType,
            ]);

            return $cached;
        }

        $this->throttle($call->provider);

        $estimate = $call->estimateMicros ?? $this->pricing->unitCost($call->provider, $call->operation);
        $reservation = $this->budgets->reserve($call->provider, $call->operation, $estimate, $call->hash(), $call->requestType);

        $started = hrtime(true);
        $response = null;
        $errorCode = null;
        $reason = null;
        $retries = (int) config('visilumo.http.retries', 2);

        try {
            for ($attempt = 0; ; $attempt++) {
                try {
                    $response = $send($this->client($call->provider, $call->timeoutSeconds));
                    $errorCode = null;
                } catch (ConnectionException) {
                    $response = null;
                    $errorCode = 'connection_error';
                }

                $reason = $response?->failed() ? ProviderErrorReasons::fromResponse($call->provider, $response) : null;
                $retryable = $response === null || $response->serverError() || ($response->status() === 429 && $reason?->isRetryable() !== false);
                if (! $retryable || $attempt >= $retries) {
                    break;
                }
                Sleep::usleep($this->backoffMicros($attempt, $response));
            }

            $duration = (int) ((hrtime(true) - $started) / 1_000_000);

            if ($retryable) {
                $errorCode ??= $response?->status() === 429 ? 'rate_limited' : 'http_'.$response?->status();
                $this->settleAndRecord($call, $reservation, false, null, $response?->status(), $duration, $errorCode);

                throw new TransientProviderError($call->provider.': '.$errorCode);
            }

            if (! $response->successful()) {
                $failure = new ProviderRequestFailed($call->provider, 'http_'.$response->status(), $response->status(), $reason);
                $this->settleAndRecord($call, $reservation, false, null, $response->status(), $duration, $failure->detailedCode());

                throw $failure;
            }

            try {
                $normalized = $normalize($response);
            } catch (ProviderRequestFailed $e) {
                $this->settleAndRecord($call, $reservation, false, null, $response->status(), $duration, $e->errorCode);

                throw $e;
            }

            $cost = $actualCost ? $actualCost($response, $normalized) : null;
            $this->settleAndRecord($call, $reservation, true, $cost, $response->status(), $duration, null, $normalized, $cacheMinutes);

            return $normalized;
        } catch (TransientProviderError|ProviderRequestFailed $e) {
            throw $e;
        } catch (ProviderNotConfigured $e) {
            $this->budgets->release($reservation, 'not_configured');

            throw $e;
        } catch (Throwable $e) {
            // Unexpected local error after the reservation: settle at the estimate (never assume free).
            $this->settleAndRecord($call, $reservation, false, null, $response?->status(), null, 'client_error');

            throw new ProviderRequestFailed($call->provider, 'client_error');
        }
    }

    private function client(string $provider, ?int $timeout = null): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout((int) config('visilumo.http.connect_timeout', 5))
            ->timeout($timeout ?? (int) (config('visilumo.http.timeouts.'.$provider) ?? config('visilumo.http.timeouts.default', 20)))
            ->withUserAgent('Visilumo/1.0')
            ->withOptions(['allow_redirects' => false]);
    }

    /** @throws TransientProviderError */
    private function throttle(string $provider): void
    {
        $perMinute = (int) (config('visilumo.http.rate_limits.'.$provider) ?? config('visilumo.http.rate_limits.default', 60));
        if (! RateLimiter::attempt('provider-rate:'.$provider, $perMinute, fn () => true, 60)) {
            throw new TransientProviderError($provider.': local_rate_limit');
        }
    }

    private function backoffMicros(int $attempt, ?Response $response): int
    {
        $retryAfter = (int) ($response?->header('Retry-After') ?: 0);
        if ($retryAfter > 0 && $retryAfter <= 10) {
            return $retryAfter * 1_000_000;
        }

        return (int) config('visilumo.http.retry_base_ms', 500) * 1000 * (2 ** $attempt);
    }

    /** @return array<string, mixed>|null */
    private function cached(ProviderCall $call): ?array
    {
        $hit = ProviderRequest::query()
            ->where('request_hash', $call->hash())
            ->where('status', ProviderRequest::STATUS_SUCCEEDED)
            ->where('cache_expires_at', '>', now())
            ->whereNotNull('response')
            ->latest('id')
            ->first();

        return $hit?->response;
    }

    /** @param array<string, mixed>|null $normalized */
    private function settleAndRecord(
        ProviderCall $call,
        ProviderRequest $reservation,
        bool $success,
        ?int $actualCost,
        ?int $httpStatus,
        ?int $duration,
        ?string $errorCode,
        ?array $normalized = null,
        int $cacheMinutes = 0,
    ): void {
        $this->budgets->settle($reservation, $success, $actualCost, $httpStatus, $duration, $errorCode, $normalized, $cacheMinutes);

        $this->usage->record($call->provider, $call->operation, [
            'provider_request_id' => $reservation->getKey(),
            'request_type' => $call->requestType,
            'estimated_cost_micros' => $reservation->estimated_cost_micros,
            'cost_micros' => (int) $reservation->actual_cost_micros,
            'success' => $success,
            'http_status' => $httpStatus,
            'duration_ms' => $duration,
            'error' => $errorCode,
            // Token usage of AI drivers: normalized responses carry it under "usage".
            'input_tokens' => $normalized['usage']['input_tokens'] ?? null,
            'output_tokens' => $normalized['usage']['output_tokens'] ?? null,
            'cached_tokens' => $normalized['usage']['cached_tokens'] ?? null,
            'web_search_calls' => $normalized['usage']['web_search_calls'] ?? null,
        ]);
    }
}
