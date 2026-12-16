<?php

namespace App\Modules\Discovery\Data;

final readonly class MatchResult
{
    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    /** @param list<MatchSignal> $signals */
    public function __construct(
        public int $confidence,
        public string $band,
        public array $signals,
        public bool $nameOnly,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'confidence' => $this->confidence,
            'band' => $this->band,
            'name_only' => $this->nameOnly,
            'signals' => array_map(fn (MatchSignal $s) => $s->toArray(), $this->signals),
        ];
    }
}
