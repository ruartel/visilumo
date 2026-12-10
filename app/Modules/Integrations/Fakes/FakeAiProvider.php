<?php

namespace App\Modules\Integrations\Fakes;

use App\Enums\DataProvenance;
use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\AiResponse;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Integrations\Support\PromptGuard;

/**
 * Deterministic, offline AI provider for local development and tests.
 * Output is clearly marked as simulated and never presented as real analysis.
 */
class FakeAiProvider implements AiProviderInterface
{
    /** @var list<AiRequest> */
    public array $requests = [];

    public function __construct(
        private readonly PromptGuard $guard,
        private readonly ApiUsageRecorder $usage,
    ) {}

    public function key(): string
    {
        return 'fake_ai';
    }

    public function generate(AiRequest $request): AiResponse
    {
        $this->requests[] = $request;

        $system = $this->guard->systemPrompt($request);
        $data = $this->guard->dataMessage($request);
        $inputTokens = (int) ceil((mb_strlen($system) + mb_strlen($data)) / 4);

        $text = $request->locale === 'he'
            ? "[סימולציה] המלצה לדוגמה עבור: {$request->purpose}. נתונים אלה אינם אמיתיים."
            : "[SIMULATED] Example recommendation for: {$request->purpose}. This is not real data.";

        $outputTokens = (int) ceil(mb_strlen($text) / 4);

        $this->usage->record('fake', 'ai.generate', [
            'organization_id' => $request->organizationId,
            'units' => $inputTokens + $outputTokens,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
        ]);

        return new AiResponse(
            text: $text,
            provider: $this->key(),
            model: $request->model ?? 'fake-model-1',
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            costMicros: 0,
            provenance: DataProvenance::Simulated,
        );
    }
}
