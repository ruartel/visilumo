<?php

namespace App\Modules\Intelligence\Data;

/**
 * Compact, evidence-based representation of one business, ready to send to a model as untrusted data.
 *
 * $data is what the model sees. $evidence maps every evidence id that appears in $data to where it
 * came from (scan_result / scan_finding / competitor_snapshot / review / geo_score / goal / business),
 * so AI output can only cite ids of THIS business and each citation can be resolved for display.
 */
final readonly class BusinessContext
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array{source: string, label: string, value: mixed, availability: string|null, collected_at: string|null, scan_result_id?: int|null, scan_finding_id?: int|null}>  $evidence
     */
    public function __construct(
        public array $data,
        public array $evidence,
        public string $hash,
        public ?int $scanId,
        public int $coverage,
    ) {}

    /** @return list<string> */
    public function evidenceIds(): array
    {
        return array_keys($this->evidence);
    }

    public function has(string $id): bool
    {
        return isset($this->evidence[$id]);
    }

    /**
     * Same context with only the given top-level sections (smaller prompts for narrow tasks).
     *
     * @param  list<string>  $sections
     * @return array<string, mixed>
     */
    public function only(array $sections): array
    {
        return array_intersect_key($this->data, array_flip($sections));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['data' => $this->data, 'evidence' => $this->evidence, 'hash' => $this->hash, 'scan_id' => $this->scanId, 'coverage' => $this->coverage];
    }

    /** @param array<string, mixed> $stored */
    public static function fromArray(array $stored): self
    {
        return new self((array) ($stored['data'] ?? []), (array) ($stored['evidence'] ?? []), (string) ($stored['hash'] ?? ''), $stored['scan_id'] ?? null, (int) ($stored['coverage'] ?? 0));
    }
}
