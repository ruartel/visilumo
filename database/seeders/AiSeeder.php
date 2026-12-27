<?php

namespace Database\Seeders;

use App\Enums\AiTaskType;
use App\Models\AiModel;
use App\Models\AiTaskRoute;
use App\Modules\Ai\Prompts\PromptRepository;
use Illuminate\Database\Seeder;

/**
 * Built-in prompts, AI task routes (fake provider by default) and the model price list.
 *
 * Prices are micro-USD per 1M tokens, copied from the providers' official pricing pages on the
 * date stored with each model (see docs/AI_PROVIDERS.md). Every paid model is seeded DISABLED: enabling one is an explicit super-admin
 * decision. Existing rows are never overwritten, so admin edits survive re-seeding.
 */
class AiSeeder extends Seeder
{
    private const CHECKED = '2026-12-16';

    /** provider, model, tier, input, cached input, output, web search per call, structured, web, temperature, notes, prices checked at (default CHECKED) */
    private const MODELS = [
        ['fake', 'fake-model-1', 'economy', 0, 0, 0, 0, true, true, true, 'Simulated responses for development and tests. Free.'],
        ['openai', 'gpt-5.4-nano', 'economy', 200_000, 20_000, 1_250_000, 10_000, true, true, false, 'Web search: $10 / 1k calls plus search content tokens billed as input.'],
        ['openai', 'gpt-5.4-mini', 'standard', 750_000, 75_000, 4_500_000, 10_000, true, true, false, 'Web search: $10 / 1k calls plus search content tokens billed as input.'],
        ['openai', 'gpt-6.3-astra', 'advanced', 8_000_000, 400_000, 40_000_000, 10_000, true, true, false, 'Prices up to 272K input tokens. Cache writes ($10 / 1M) are not counted in cost estimates. Reasoning tokens are billed as output and use max output tokens: raise the route limits and cost cap before use.', '2026-12-27'],
        ['anthropic', 'claude-haiku-5-5', 'economy', 100_000, 10_000, 500_000, 10_000, true, true, false, 'Prices up to 100K input tokens. Web search $10 / 1k searches. API 2026-10-21 rejects temperature.'],
        ['anthropic', 'claude-sonnet-5-5', 'standard', 2_000_000, 100_000, 10_000_000, 10_000, true, true, false, 'Web search $10 / 1k searches. API 2026-10-21 rejects temperature.'],
        ['gemini', 'gemini-3.1-flash-lite', 'economy', 250_000, null, 1_500_000, 14_000, true, true, true, 'Grounding with Google Search: 5,000 prompts/month free, then $14 / 1k.'],
        ['gemini', 'gemini-3.6-flash', 'standard', 750_000, null, 3_750_000, 14_000, true, true, true, 'Price valid through 2026-12-31; from 2027-01-01 $1.50 in / $7.50 out per 1M. Update before enabling.'],
    ];

    public function run(): void
    {
        app(PromptRepository::class)->ensureSeeded();

        foreach (self::MODELS as $row) {
            [$provider, $model, $tier, $in, $cached, $out, $search, $structured, $web, $temperature, $notes] = $row;
            AiModel::query()->firstOrCreate(['provider' => $provider, 'model' => $model], [
                'label' => $model,
                'tier' => $tier,
                'is_enabled' => $provider === 'fake',
                'input_micros_per_mtok' => $in,
                'cached_input_micros_per_mtok' => $cached,
                'output_micros_per_mtok' => $out,
                'web_search_micros_per_call' => $search,
                'supports_structured_output' => $structured,
                'supports_web_search' => $web,
                'supports_temperature' => $temperature,
                'prices_checked_at' => $provider === 'fake' ? null : ($row[11] ?? self::CHECKED),
                'notes' => $notes,
            ]);
        }

        foreach (AiTaskType::cases() as $task) {
            $defaults = (array) config('visilumo.ai.routes.'.$task->value, []);
            AiTaskRoute::query()->firstOrCreate(['task_type' => $task->value], [
                'provider' => (string) config('visilumo.ai.default_provider', 'fake'),
                'model' => (string) config('visilumo.ai.default_model', 'fake-model-1'),
                'max_input_tokens' => (int) ($defaults['max_input_tokens'] ?? 8000),
                'max_output_tokens' => (int) ($defaults['max_output_tokens'] ?? 1500),
                'timeout_seconds' => 60,
                'max_retries' => 1,
                'max_validation_retries' => 1,
                'web_search' => $task === AiTaskType::GeoVisibilityQuery,
                'is_enabled' => (bool) ($defaults['is_enabled'] ?? true),
            ]);
        }
    }
}
