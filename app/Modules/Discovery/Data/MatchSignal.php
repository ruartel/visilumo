<?php

namespace App\Modules\Discovery\Data;

/** One explainable contribution to an identity-match score. */
final readonly class MatchSignal
{
    /**
     * @param  'match'|'partial'|'mismatch'|'missing'  $outcome
     */
    public function __construct(
        public string $key,
        public int $weight,
        public int $points,
        public string $outcome,
    ) {}

    /** @return array{key: string, weight: int, points: int, outcome: string} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'weight' => $this->weight, 'points' => $this->points, 'outcome' => $this->outcome];
    }
}
