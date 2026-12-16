<?php

namespace App\Modules\Ai\Data;

/** Resolved routing for one task: which provider and model, with limits. */
final readonly class AiRoute
{
    public function __construct(
        public string $taskType,
        public string $provider,
        public string $model,
        public ?string $fallbackProvider = null,
        public ?string $fallbackModel = null,
        public int $maxInputTokens = 8000,
        public int $maxOutputTokens = 1500,
        public ?float $temperature = null,
        public int $timeoutSeconds = 60,
        public int $maxRetries = 1,
        public int $maxValidationRetries = 1,
        public ?int $maxCostMicros = null,
        public bool $webSearch = false,
        public bool $enabled = true,
    ) {}

    public function withProvider(string $provider, string $model, bool $webSearch): self
    {
        return new self($this->taskType, $provider, $model, null, null, $this->maxInputTokens, $this->maxOutputTokens,
            $this->temperature, $this->timeoutSeconds, $this->maxRetries, $this->maxValidationRetries, $this->maxCostMicros, $webSearch, $this->enabled);
    }
}
