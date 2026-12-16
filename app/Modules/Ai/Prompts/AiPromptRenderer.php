<?php

namespace App\Modules\Ai\Prompts;

use App\Modules\Ai\Exceptions\AiException;

/**
 * Safe placeholder substitution for prompt templates: {{ name }} only. No Blade, no PHP, no expressions,
 * no includes. Unknown placeholders and variables outside the allowed list are rejected; values are
 * flattened to short single-line strings and cannot inject new placeholders.
 */
class AiPromptRenderer
{
    public const PLACEHOLDER = '/\{\{\s*([a-z][a-z0-9_]{0,40})\s*\}\}/';

    public const MAX_VALUE_LENGTH = 500;

    /** @return list<string> placeholder names used by $template */
    public function placeholders(string $template): array
    {
        preg_match_all(self::PLACEHOLDER, $template, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Validates a template against its allowed variables. Returns a list of problems (empty = valid).
     *
     * @param  list<string>  $allowed
     * @return list<string>
     */
    public function problems(string $template, array $allowed): array
    {
        $problems = [];
        foreach ($this->placeholders($template) as $name) {
            if (! in_array($name, $allowed, true)) {
                $problems[] = "Unknown variable {{{$name}}}";
            }
        }
        // Anything that looks like template code other than our placeholders is refused.
        $stripped = preg_replace(self::PLACEHOLDER, '', $template) ?? '';
        if (preg_match('/\{\{|\}\}|\{!!|@php|<\?php|<\?=|\{%/i', $stripped)) {
            $problems[] = 'Only {{variable}} placeholders are allowed.';
        }

        return $problems;
    }

    /**
     * @param  list<string>  $allowed
     * @param  array<string, scalar|null>  $variables
     *
     * @throws AiException
     */
    public function render(string $template, array $allowed, array $variables): string
    {
        if ($this->problems($template, $allowed) !== []) {
            throw new AiException('invalid_prompt', 'Prompt template uses variables that are not allowed.');
        }

        return preg_replace_callback(self::PLACEHOLDER, function (array $m) use ($variables) {
            $value = $variables[$m[1]] ?? '';

            return $this->clean(is_scalar($value) ? (string) $value : '');
        }, $template) ?? '';
    }

    private function clean(string $value): string
    {
        $value = str_replace(['{{', '}}', '{!!', '!!}'], '', $value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';

        return mb_substr(trim($value), 0, self::MAX_VALUE_LENGTH);
    }
}
