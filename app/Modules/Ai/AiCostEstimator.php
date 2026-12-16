<?php

namespace App\Modules\Ai;

use App\Models\AiModel;

/**
 * Token-based cost in micro-USD from the admin-managed ai_models price table (never hard-coded).
 * cost = input × input_price + cached × cached_price + output × output_price (per 1M tokens) + web searches × price.
 * A paid model without a configured price is estimated conservatively (unknown_model_estimate_micros).
 */
class AiCostEstimator
{
    /** @var array<string, AiModel|null> */
    private array $models = [];

    public function estimate(string $provider, string $model, int $inputTokens, int $maxOutputTokens, bool $webSearch = false): int
    {
        if ($provider === 'fake') {
            return 0;
        }
        $row = $this->model($provider, $model);
        if (! $row || ($row->input_micros_per_mtok === 0 && $row->output_micros_per_mtok === 0)) {
            return (int) config('visilumo.ai.budgets.unknown_model_estimate_micros', 50_000);
        }

        return $this->compute($row, $inputTokens, 0, $maxOutputTokens, $webSearch ? 1 : 0);
    }

    public function actual(string $provider, string $model, int $inputTokens, int $cachedTokens, int $outputTokens, int $webSearchCalls): ?int
    {
        if ($provider === 'fake') {
            return 0;
        }
        $row = $this->model($provider, $model);

        return $row ? $this->compute($row, $inputTokens, $cachedTokens, $outputTokens, $webSearchCalls) : null;
    }

    public static function tokens(string $text): int
    {
        // Rough, provider-independent estimate (about 4 characters per token; Hebrew is denser, so 3).
        $chars = mb_strlen($text);
        $hebrew = preg_match_all('/\p{Hebrew}/u', $text);

        return (int) ceil(($chars - $hebrew) / 4 + $hebrew / 3);
    }

    private function compute(AiModel $row, int $input, int $cached, int $output, int $searches): int
    {
        $uncached = max(0, $input - $cached);
        $cachedPrice = $row->cached_input_micros_per_mtok ?? $row->input_micros_per_mtok;

        return (int) ceil(
            ($uncached * $row->input_micros_per_mtok + $cached * $cachedPrice + $output * $row->output_micros_per_mtok) / 1_000_000
        ) + $searches * $row->web_search_micros_per_call;
    }

    private function model(string $provider, string $model): ?AiModel
    {
        $key = $provider.'|'.$model;
        if (! array_key_exists($key, $this->models)) {
            $this->models[$key] = AiModel::query()->where('provider', $provider)->where('model', $model)->first();
        }

        return $this->models[$key];
    }
}
