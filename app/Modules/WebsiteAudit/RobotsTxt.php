<?php

namespace App\Modules\WebsiteAudit;

/**
 * Minimal robots.txt parser (RFC 9309): groups by user-agent, Allow/Disallow with longest match,
 * "*" and "$" wildcards, Sitemap lines. The group for our product token wins over "*".
 */
class RobotsTxt
{
    /** @var array<string, list<array{0: bool, 1: string}>> agent => [allow?, pattern] */
    private array $groups = [];

    /** @var list<string> */
    public array $sitemaps = [];

    public function __construct(string $content)
    {
        $agents = [];
        $lastWasAgent = false;
        foreach (preg_split('/\r\n|\r|\n/', mb_substr($content, 0, 500_000)) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                $agents = $lastWasAgent ? [...$agents, strtolower($value)] : [strtolower($value)];
                foreach ($agents as $agent) {
                    $this->groups[$agent] ??= [];
                }
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;

            if ($field === 'sitemap' && $value !== '') {
                $this->sitemaps[] = $value;
            } elseif (($field === 'allow' || $field === 'disallow') && $agents !== []) {
                foreach ($agents as $agent) {
                    if ($value !== '') {
                        $this->groups[$agent][] = [$field === 'allow', $value];
                    }
                }
            }
        }
    }

    public function allows(string $path, string $productToken = 'visilumobot'): bool
    {
        $rules = $this->groups[strtolower($productToken)] ?? $this->groups['*'] ?? [];
        $best = null;
        $bestLength = -1;
        foreach ($rules as [$allow, $pattern]) {
            if ($this->matches($pattern, $path) && (strlen($pattern) > $bestLength || (strlen($pattern) === $bestLength && $allow))) {
                $best = $allow;
                $bestLength = strlen($pattern);
            }
        }

        return $best ?? true;
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $regex = '#^'.str_replace('\*', '.*', preg_quote(rtrim($pattern, '$'), '#')).($anchored ? '$' : '').'#';

        return (bool) preg_match($regex, $path);
    }
}
