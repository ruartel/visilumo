<?php

namespace App\Modules\Ai;

use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Fakes\FakeAiProvider;
use App\Modules\Integrations\Providers\AnthropicAiProvider;
use App\Modules\Integrations\Providers\GeminiAiProvider;
use App\Modules\Integrations\Providers\OpenAiProvider;
use InvalidArgumentException;
use LogicException;

/**
 * Known AI provider drivers. Several can be active at once (one per task route, several for GEO).
 * Real drivers still need VISILUMO_PAID_APIS_ENABLED and an enabled provider_settings row (ApiCostGuard).
 * Perplexity is listed in docs as a blocker: its pricing could not be verified, so no driver is shipped.
 */
class AiProviderRegistry
{
    public const KEYS = ['fake', 'openai', 'anthropic', 'gemini'];

    /** @var array<string, class-string<AiProviderInterface>> */
    private const DRIVERS = [
        'fake' => FakeAiProvider::class,
        'openai' => OpenAiProvider::class,
        'anthropic' => AnthropicAiProvider::class,
        'gemini' => GeminiAiProvider::class,
    ];

    public function get(string $key): AiProviderInterface
    {
        if (! isset(self::DRIVERS[$key])) {
            throw new InvalidArgumentException("AI provider [{$key}] is not implemented.");
        }
        if ($key !== 'fake' && app()->environment('testing') && ! app()->bound('ai.allow_paid_drivers_in_tests')) {
            throw new LogicException("Paid AI provider [{$key}] cannot be used in the testing environment.");
        }

        return app(self::DRIVERS[$key]);
    }

    public function has(string $key): bool
    {
        return isset(self::DRIVERS[$key]);
    }

    public function isPaid(string $key): bool
    {
        return $key !== 'fake';
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return ['fake' => 'Fake (offline, free)', 'openai' => 'OpenAI', 'anthropic' => 'Anthropic Claude', 'gemini' => 'Google Gemini'];
    }
}
