<?php

namespace App\Modules\Ai;

use App\Enums\AiTaskType;
use App\Enums\DataProvenance;
use App\Models\AiExecution;
use App\Models\AiModel;
use App\Models\AiPromptVersion;
use App\Modules\Ai\Data\AiResult;
use App\Modules\Ai\Data\AiRoute;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Ai\Prompts\AiPromptRenderer;
use App\Modules\Ai\Prompts\PromptCatalog;
use App\Modules\Ai\Prompts\PromptRepository;
use App\Modules\Ai\Schemas\AiSchemas;
use App\Modules\Ai\Support\SafeLink;
use App\Modules\Integrations\Budget\ApiBudgetService;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\AiResponse;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\UsageContext;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The single entry point for AI work. Controllers, jobs and Livewire never talk to providers.
 *
 * run():
 *  1. kill switch and route checks;
 *  2. renders the published prompt version (safe placeholders) and serializes the context as untrusted data;
 *  3. enforces the route's input-token limit and per-call cost cap, and that paid models are enabled;
 *  4. reuses a previous successful execution with the same organization, task, prompt version, model and
 *     context hash (never across organizations) instead of paying again;
 *  5. locks the dedup key so repeated events or job retries cannot run the same generation twice;
 *  6. calls the provider inside UsageContext (attribution + AI budgets, reserved atomically per call);
 *  7. validates the structured output (schema + evidence), retrying a bounded number of times;
 *  8. falls back to the route's fallback provider only if that call also fits the cost cap and the budgets;
 *  9. records an ai_executions row with tokens, cost, prompt version and status.
 */
class AiManager
{
    public function __construct(
        private readonly AiSettings $settings,
        private readonly AiModelRouter $router,
        private readonly AiProviderRegistry $registry,
        private readonly PromptRepository $prompts,
        private readonly AiPromptRenderer $renderer,
        private readonly AiResponseValidator $validator,
        private readonly AiCostEstimator $costs,
        private readonly ApiBudgetService $budgets,
        private readonly UsageContext $usage,
    ) {}

    /** @throws AiException */
    public function run(AiTaskRequest $r): AiResult
    {
        if ($this->settings->killSwitchEnabled()) {
            throw AiException::killSwitch();
        }

        $route = $this->router->resolve($r->task);
        if ($r->providerOverride) {
            $route = $route->withProvider($r->providerOverride, $r->modelOverride ?? $route->model, $r->webSearchOverride ?? false);
        }
        if (! $route->enabled) {
            throw new AiException('route_disabled');
        }

        $version = $r->promptVersionId
            ? AiPromptVersion::query()->with('prompt')->findOrFail($r->promptVersionId)
            : $this->prompts->published($r->promptKey ?? $r->task->value);
        $allowed = PromptCatalog::variablesFor($version->prompt?->key ?? $r->task->value);
        $variables = $r->variables + [
            'language' => $r->locale === 'en' ? 'English' : 'Hebrew',
            'today' => now()->toDateString(),
        ];
        $system = $this->renderer->render($version->system_instructions, $allowed, $variables);
        $instruction = $this->renderer->render($version->user_template, $allowed, $variables);

        $schema = AiSchemas::for($r->task);
        $untrusted = $r->untrusted;
        if ($r->context !== []) {
            $untrusted = ['business_context' => json_encode($r->context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)] + $untrusted;
        }

        $inputTokens = AiCostEstimator::tokens($system.$instruction.implode('', $untrusted).($r->plainQuestion ?? ''));
        if ($inputTokens > $route->maxInputTokens) {
            throw new AiException('context_too_large');
        }

        $contextHash = hash('sha256', json_encode([$this->canonical($r->context), $untrusted, $r->plainQuestion], JSON_UNESCAPED_UNICODE));
        $dedupKey = hash('sha256', json_encode([
            $r->business?->organization_id, $r->business?->getKey(), $r->task->value, $version->getKey(),
            $route->provider, $route->model, $route->webSearch, $contextHash, $variables['language'], $r->sampleKey,
        ]));

        if ($r->allowReuse && ($reused = $this->reuse($r, $dedupKey, $version, $route, $contextHash)) !== null) {
            return $reused;
        }

        $lock = Cache::lock('ai-exec:'.$dedupKey, $route->timeoutSeconds * 3 + 60);
        if (! $lock->get()) {
            throw new AiException('busy');
        }

        $execution = AiExecution::create([
            'organization_id' => $r->business?->organization_id,
            'business_id' => $r->business?->getKey(),
            'user_id' => $r->user?->getKey(),
            'scan_id' => $r->scanId,
            'task_type' => $r->task->value,
            'provider' => $route->provider,
            'model' => $route->model,
            'ai_prompt_version_id' => $version->getKey(),
            'context_hash' => $contextHash,
            'dedup_key' => $dedupKey,
            'status' => 'running',
            'web_search' => $route->webSearch,
        ]);
        $started = hrtime(true);

        try {
            $request = fn (AiRoute $route, ?string $repair) => new AiRequest(
                purpose: $r->task->value,
                instructions: $system,
                untrustedContext: $untrusted,
                locale: $r->locale,
                maxOutputTokens: $route->maxOutputTokens,
                model: $route->model,
                organizationId: $r->business?->organization_id,
                responseSchema: $schema ? AiSchemas::forProvider($schema) : null,
                schemaName: $r->task->value,
                webSearch: $route->webSearch,
                temperature: $route->temperature,
                timeoutSeconds: $route->timeoutSeconds,
                businessId: $r->business?->getKey(),
                plainQuestion: $r->plainQuestion,
                taskInstruction: $repair ? $instruction."\n\n".$repair : $instruction,
            );

            $detail = null;
            $lastError = 'cost_too_high'; // stays when no candidate fits the per-call cost cap
            foreach ($this->candidates($route, $inputTokens) as [$candidate, $estimate]) {
                $lastError = 'provider_error';
                $detail = null;
                $execution->forceFill(['provider' => $candidate->provider, 'model' => $candidate->model, 'used_fallback' => $candidate !== $route, 'estimated_cost_micros' => $estimate])->save();
                $repair = null;

                for ($attempt = 0; $attempt <= $candidate->maxValidationRetries; $attempt++) {
                    try {
                        $response = $this->call($candidate, $request($candidate, $repair), $r, $execution);
                    } catch (ApiCallBlocked $e) {
                        $lastError = $e->reason === 'budget_exceeded' ? 'budget_exceeded' : 'provider_unavailable';
                        $detail = match ($e->reason) {
                            'budget_exceeded' => null,
                            'kill_switch' => 'api_kill_switch',
                            default => $e->reason,
                        };
                        if ($e->reason === 'kill_switch' || $e->reason === 'budget_exceeded') {
                            break 2; // Never try a fallback when spending is blocked.
                        }

                        continue 2;
                    } catch (TransientProviderError|ProviderRequestFailed|ProviderNotConfigured $e) {
                        $lastError = $e instanceof ProviderNotConfigured ? 'provider_unavailable' : 'provider_error';
                        $detail = match (true) {
                            $e instanceof ProviderNotConfigured => 'not_configured',
                            $e instanceof ProviderRequestFailed => $e->detailedCode(),
                            default => (string) str($e->getMessage())->afterLast(': '), // "openai: rate_limited"
                        };

                        continue 2;
                    }

                    if ($schema === null && trim($response->text) === '') {
                        // Never store an empty answer as a result: a GEO run would count it as "not mentioned".
                        $lastError = 'invalid_output';
                        $detail = $response->truncated() ? 'truncated' : 'empty_answer';

                        continue 2;
                    }

                    if ($schema === null) {
                        return $this->succeed($execution, ['text' => mb_substr(trim($response->text), 0, 20_000)], $response, $started);
                    }

                    $check = $this->validator->validate($response->text, $schema, $r->evidenceIds);
                    if ($check['ok']) {
                        return $this->succeed($execution, $check['data'], $response, $started);
                    }

                    $lastError = 'invalid_output';
                    $detail = $response->truncated() ? 'truncated' : null;
                    $execution->forceFill(['validation_errors' => $check['errors']])->save();
                    $repair = 'Your previous answer did not match the required JSON schema ('.implode('; ', array_slice($check['errors'], 0, 5)).'). Return only valid JSON that matches the schema, citing only evidence ids present in the data.';
                }
            }

            throw new AiException($lastError, detail: $detail);
        } catch (AiException $e) {
            $this->fail($execution, $e, $started);

            throw $e;
        } catch (Throwable $e) {
            report($e);
            $failure = new AiException('provider_error', detail: 'internal_error');
            $this->fail($execution, $failure, $started);

            throw $failure;
        } finally {
            $lock->release();
        }
    }

    /** Whether a task can currently run at all (kill switch, route). Used to hide buttons. */
    public function available(AiTaskType $task): bool
    {
        return ! $this->settings->killSwitchEnabled() && $this->router->resolve($task)->enabled;
    }

    /**
     * Primary route plus fallback, each with its estimate; a candidate that exceeds the cost cap is skipped,
     * and the fallback is only used when the remaining budgets can afford it.
     *
     * @return \Generator<int, array{0: AiRoute, 1: int}>
     */
    private function candidates(AiRoute $route, int $inputTokens): \Generator
    {
        $maxCost = $route->maxCostMicros ?? $this->settings->maxCostPerCallMicros();
        $estimate = $this->estimate($route, $inputTokens);
        $primaryAllowed = $estimate <= $maxCost;
        if ($primaryAllowed) {
            yield [$route, $estimate];
        }

        if ($route->fallbackProvider && $route->fallbackModel) {
            $fallback = $route->withProvider($route->fallbackProvider, $route->fallbackModel, false);
            $fallbackEstimate = $this->estimate($fallback, $inputTokens);
            if ($fallbackEstimate <= $maxCost && $this->budgets->canAfford($fallbackEstimate)) {
                yield [$fallback, $fallbackEstimate];
            }
        } elseif (! $primaryAllowed) {
            throw new AiException('cost_too_high');
        }
    }

    private function estimate(AiRoute $route, int $inputTokens): int
    {
        return $this->costs->estimate($route->provider, $route->model, $inputTokens, $route->maxOutputTokens, $route->webSearch);
    }

    /** @throws ApiCallBlocked|TransientProviderError|ProviderRequestFailed|ProviderNotConfigured */
    private function call(AiRoute $route, AiRequest $request, AiTaskRequest $r, AiExecution $execution): AiResponse
    {
        $model = null;
        if ($this->registry->isPaid($route->provider)) {
            $model = AiModel::query()->where('provider', $route->provider)->where('model', $route->model)->first();
            if (! $model || ! $model->is_enabled) {
                throw ApiCallBlocked::modelDisabled($route->provider, $route->model);
            }
        }

        $provider = $this->registry->get($route->provider);
        $request = new AiRequest(...array_merge(get_object_vars($request), [
            'estimatedCostMicros' => (int) $execution->estimated_cost_micros,
            'sampleKey' => $r->sampleKey,
            'webSearch' => $request->webSearch && $provider->capabilities()->webSearch,
            'temperature' => $provider->capabilities()->temperature && ($model->supports_temperature ?? true) ? $request->temperature : null,
        ]));

        $execution->increment('attempts');

        $response = $this->usage->runFor(
            $r->business?->organization_id,
            $r->scanId,
            fn () => $this->usage->runForAi(
                ['task_type' => $r->task->value, 'model' => $route->model, 'ai_execution_id' => $execution->getKey()],
                fn () => $provider->generate($request),
            ),
            $r->business?->getKey(),
            $r->user?->getKey(),
        );

        $execution->forceFill([
            'input_tokens' => $execution->input_tokens + $response->inputTokens,
            'output_tokens' => $execution->output_tokens + $response->outputTokens,
            'cached_tokens' => $execution->cached_tokens + $response->cachedTokens,
            'web_search_calls' => $execution->web_search_calls + $response->webSearchCalls,
            'cost_micros' => $execution->cost_micros + $response->costMicros,
        ])->save();

        return $response;
    }

    /** @param array<string, mixed> $output */
    private function succeed(AiExecution $execution, array $output, AiResponse $response, int|float $started): AiResult
    {
        $execution->forceFill([
            'status' => 'succeeded',
            'output' => $output,
            'error_code' => null,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ])->save();

        return new AiResult(
            output: $output,
            execution: $execution,
            provenance: $response->provenance === DataProvenance::Simulated ? DataProvenance::Simulated : DataProvenance::Recommendation,
            citations: SafeLink::filterCitations($response->citations),
            webGrounded: $response->webGrounded,
        );
    }

    private function fail(AiExecution $execution, AiException $e, int|float $started): void
    {
        $execution->forceFill([
            'status' => match ($e->errorCode) {
                'invalid_output' => 'invalid',
                'budget_exceeded', 'provider_unavailable', 'cost_too_high' => 'blocked',
                default => 'failed',
            },
            'error_code' => $e->detailedCode(),
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ])->save();
    }

    private function reuse(AiTaskRequest $r, string $dedupKey, AiPromptVersion $version, AiRoute $route, string $contextHash): ?AiResult
    {
        $days = $this->settings->reuseDays();
        if ($days <= 0) {
            return null;
        }

        $previous = AiExecution::query()
            ->where('dedup_key', $dedupKey)
            ->where('status', 'succeeded')
            ->where('organization_id', $r->business?->organization_id) // never across tenants
            ->where('created_at', '>=', now()->subDays($days))
            ->latest('id')
            ->first();
        if (! $previous || ! is_array($previous->output)) {
            return null;
        }

        $execution = AiExecution::create([
            'organization_id' => $r->business?->organization_id,
            'business_id' => $r->business?->getKey(),
            'user_id' => $r->user?->getKey(),
            'scan_id' => $r->scanId,
            'task_type' => $r->task->value,
            'provider' => $previous->provider,
            'model' => $previous->model,
            'ai_prompt_version_id' => $version->getKey(),
            'context_hash' => $contextHash,
            'dedup_key' => $dedupKey,
            'status' => 'reused',
            'output' => $previous->output,
            'reused_execution_id' => $previous->getKey(),
        ]);

        return new AiResult(
            output: $previous->output,
            execution: $execution,
            provenance: $previous->provider === 'fake' ? DataProvenance::Simulated : DataProvenance::Recommendation,
            reused: true,
        );
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => $this->canonical($v), $value);
    }
}
