<?php

namespace App\Modules\Scans\Scoring;

final readonly class ScoreResult
{
    /**
     * @param  array<string, array{weight: int, value: int|null, status: string, factors: array<string, mixed>}>  $components
     */
    public function __construct(
        public ?int $score,
        public int $coverage,
        public array $components,
        public bool $simulated,
        public string $modelVersion,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'coverage' => $this->coverage,
            'simulated' => $this->simulated,
            'model_version' => $this->modelVersion,
            'components' => $this->components,
        ];
    }
}
