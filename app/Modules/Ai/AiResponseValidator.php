<?php

namespace App\Modules\Ai;

use App\Modules\Ai\Schemas\StructuredOutputValidator;

/**
 * Turns raw model text into validated structured data, or reports why it cannot.
 *
 * 1. Safe parsing: size cap, optional ```json fence, json_decode with depth limit (no eval, no objects).
 * 2. Schema validation (types, required fields, enums, lengths) with unknown keys dropped.
 * 3. Evidence validation: every id in an "evidence_ids" array must be one of the ids of the current
 *    business context. Unknown ids are removed (they could point at another tenant's data or at nothing);
 *    an item whose evidence is required and ends up empty is dropped, so no unsupported claim is rendered.
 *    When more than half of all cited ids were unknown the whole output is rejected (likely fabricated).
 */
class AiResponseValidator
{
    public const MAX_BYTES = 200_000;

    /** @var array<string, true> */
    private array $allowed = [];

    private int $cited = 0;

    private int $rejected = 0;

    private int $droppedItems = 0;

    public function __construct(private readonly StructuredOutputValidator $schemaValidator) {}

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $allowedEvidenceIds
     * @return array{ok: bool, data: array<string, mixed>|null, errors: list<string>, stats: array<string, int>}
     */
    public function validate(string $raw, array $schema, array $allowedEvidenceIds): array
    {
        $decoded = $this->parse($raw);
        if (! is_array($decoded)) {
            return ['ok' => false, 'data' => null, 'errors' => ['invalid_json'], 'stats' => []];
        }

        [$clean, $errors] = $this->schemaValidator->validate($decoded, $schema);
        if ($errors !== []) {
            return ['ok' => false, 'data' => null, 'errors' => array_slice($errors, 0, 20), 'stats' => []];
        }

        $this->allowed = array_fill_keys($allowedEvidenceIds, true);
        $this->cited = $this->rejected = $this->droppedItems = 0;
        $clean = $this->filterEvidence($clean, $schema);

        $stats = ['cited' => $this->cited, 'rejected' => $this->rejected, 'dropped_items' => $this->droppedItems];
        if ($this->cited > 0 && $this->rejected * 2 > $this->cited) {
            return ['ok' => false, 'data' => null, 'errors' => ['unknown_evidence'], 'stats' => $stats];
        }

        return ['ok' => true, 'data' => is_array($clean) ? $clean : [], 'errors' => [], 'stats' => $stats];
    }

    public function parse(string $raw): mixed
    {
        if (strlen($raw) > self::MAX_BYTES) {
            return null;
        }
        $text = trim($raw);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $m)) {
            $text = $m[1];
        }
        if (! str_starts_with($text, '{')) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            if ($start === false || $end === false || $end <= $start) {
                return null;
            }
            $text = substr($text, $start, $end - $start + 1);
        }

        try {
            return json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    /** @param array<string, mixed> $schema */
    private function filterEvidence(mixed $value, array $schema): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value) && isset($schema['items'])) {
            $out = [];
            foreach ($value as $item) {
                $filtered = $this->filterEvidence($item, $schema['items']);
                if (is_array($filtered) && ! array_is_list($filtered) && $this->missingRequiredEvidence($filtered, $schema['items'])) {
                    $this->droppedItems++;

                    continue;
                }
                $out[] = $filtered;
            }

            return $out;
        }

        $properties = (array) ($schema['properties'] ?? []);
        foreach ($value as $key => $item) {
            $propSchema = $properties[$key] ?? [];
            if (isset($propSchema['x-evidence']) && is_array($item)) {
                $value[$key] = $this->filterIds($item);
            } elseif (is_array($item)) {
                $value[$key] = $this->filterEvidence($item, $propSchema);
            }
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $schema
     */
    private function missingRequiredEvidence(array $item, array $schema): bool
    {
        foreach ((array) ($schema['properties'] ?? []) as $key => $prop) {
            if (($prop['x-evidence'] ?? null) !== 'required') {
                continue;
            }
            // Statements that only report missing data or give advice may stand without evidence.
            if (in_array($item['kind'] ?? null, ['missing'], true)) {
                return false;
            }
            $ids = $item[$key] ?? [];
            if (! is_array($ids) || $ids === [] || array_filter($ids, fn ($id) => isset($this->allowed[$id])) === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<string>
     */
    private function filterIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $this->cited++;
            if (is_string($id) && isset($this->allowed[$id])) {
                $out[] = $id;
            } else {
                $this->rejected++;
            }
        }

        return array_values(array_unique($out));
    }
}
