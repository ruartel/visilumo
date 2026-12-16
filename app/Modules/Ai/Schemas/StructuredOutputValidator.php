<?php

namespace App\Modules\Ai\Schemas;

/**
 * Validates decoded JSON against a JSON-schema subset (type, properties, required, additionalProperties,
 * items, enum, minLength, maxLength, minItems, maxItems, minimum, maximum, pattern).
 *
 * Returns the sanitized value (unknown properties removed, strings trimmed) and a list of errors.
 * Never evaluates anything: the schema is data defined in code (AiSchemas).
 */
class StructuredOutputValidator
{
    /** @var list<string> */
    private array $errors = [];

    /**
     * @param  array<string, mixed>  $schema
     * @return array{0: mixed, 1: list<string>}
     */
    public function validate(mixed $value, array $schema): array
    {
        $this->errors = [];
        $clean = $this->check($value, $schema, '$');

        return [$clean, $this->errors];
    }

    /** @param array<string, mixed> $schema */
    private function check(mixed $value, array $schema, string $path): mixed
    {
        $types = (array) ($schema['type'] ?? []);
        if ($types !== [] && ! $this->matchesType($value, $types)) {
            $this->errors[] = "{$path}: expected ".implode('|', $types).', got '.get_debug_type($value);

            return null;
        }
        if ($value === null) {
            return null;
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $this->errors[] = "{$path}: value not allowed";

            return null;
        }

        if (is_string($value)) {
            $value = trim($value);
            $len = mb_strlen($value);
            if (isset($schema['minLength']) && $len < $schema['minLength']) {
                $this->errors[] = "{$path}: too short";
            }
            if (isset($schema['maxLength']) && $len > $schema['maxLength']) {
                $this->errors[] = "{$path}: too long";
            }
            if (isset($schema['pattern']) && ! preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value)) {
                $this->errors[] = "{$path}: invalid format";
            }

            return $value;
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $this->errors[] = "{$path}: below minimum";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $this->errors[] = "{$path}: above maximum";
            }

            return $value;
        }

        if (is_array($value) && array_is_list($value) && in_array('array', $types, true)) {
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                $this->errors[] = "{$path}: too few items";
            }
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                $this->errors[] = "{$path}: too many items";
                $value = array_slice($value, 0, (int) $schema['maxItems']);
            }
            $out = [];
            foreach ($value as $i => $item) {
                $out[] = isset($schema['items']) ? $this->check($item, $schema['items'], "{$path}[{$i}]") : $item;
            }

            return $out;
        }

        if (is_array($value)) {
            $out = [];
            $properties = (array) ($schema['properties'] ?? []);
            foreach ((array) ($schema['required'] ?? []) as $required) {
                if (! array_key_exists($required, $value)) {
                    $this->errors[] = "{$path}.{$required}: required";
                }
            }
            foreach ($value as $key => $item) {
                if (! isset($properties[$key])) {
                    // additionalProperties: false — unknown keys are dropped, never rendered.
                    continue;
                }
                $out[$key] = $this->check($item, $properties[$key], "{$path}.{$key}");
            }

            return $out;
        }

        return $value;
    }

    /** @param list<string> $types */
    private function matchesType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
