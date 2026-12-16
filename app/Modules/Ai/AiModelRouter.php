<?php

namespace App\Modules\Ai;

use App\Enums\AiTaskType;
use App\Models\AiTaskRoute;
use App\Modules\Ai\Data\AiRoute;

/**
 * Task → provider/model routing. Admin routes (ai_task_routes) win over config defaults
 * (visilumo.ai.routes + default_provider/default_model). Routes are cached per request.
 */
class AiModelRouter
{
    /** @var array<string, AiRoute> */
    private array $cache = [];

    public function resolve(AiTaskType $task): AiRoute
    {
        return $this->cache[$task->value] ??= $this->load($task);
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    private function load(AiTaskType $task): AiRoute
    {
        $defaults = (array) config('visilumo.ai.routes.'.$task->value, []);
        $row = AiTaskRoute::query()->where('task_type', $task->value)->first();

        if ($row) {
            return new AiRoute(
                taskType: $task->value,
                provider: $row->provider,
                model: $row->model,
                fallbackProvider: $row->fallback_provider ?: null,
                fallbackModel: $row->fallback_model ?: null,
                maxInputTokens: (int) $row->max_input_tokens,
                maxOutputTokens: (int) $row->max_output_tokens,
                temperature: $row->temperature,
                timeoutSeconds: (int) $row->timeout_seconds,
                maxRetries: (int) $row->max_retries,
                maxValidationRetries: (int) $row->max_validation_retries,
                maxCostMicros: $row->max_cost_micros,
                webSearch: (bool) $row->web_search,
                enabled: (bool) $row->is_enabled,
            );
        }

        return new AiRoute(
            taskType: $task->value,
            provider: (string) config('visilumo.ai.default_provider', 'fake'),
            model: (string) config('visilumo.ai.default_model', 'fake-model-1'),
            maxInputTokens: (int) ($defaults['max_input_tokens'] ?? 8000),
            maxOutputTokens: (int) ($defaults['max_output_tokens'] ?? 1500),
            enabled: (bool) ($defaults['is_enabled'] ?? true),
        );
    }
}
