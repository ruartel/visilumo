<?php

namespace App\Modules\Ai\Support;

/**
 * Validates URLs produced by AI models or providers before they are shown as links: http(s) only,
 * a public-looking host, no credentials, no IP literals, bounded length. Never fetched server-side.
 */
class SafeLink
{
    public static function isDisplayable(?string $url): bool
    {
        if (! is_string($url) || $url === '' || strlen($url) > 2048) {
            return false;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || ! str_contains($host, '.') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return false;
        }
        if (in_array($host, ['localhost'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9.\-]+$/', $host) || (bool) preg_match('/^xn--/', $host);
    }

    public static function host(?string $url): ?string
    {
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
        if (! is_string($host)) {
            return null;
        }
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /**
     * @param  array<int, mixed>  $citations
     * @return list<array{url: string, title: string|null}>
     */
    public static function filterCitations(array $citations, int $max = 20): array
    {
        $out = [];
        $seen = [];
        foreach ($citations as $citation) {
            $url = is_array($citation) ? ($citation['url'] ?? null) : $citation;
            if (! self::isDisplayable($url) || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $title = is_array($citation) && is_string($citation['title'] ?? null) ? mb_substr(strip_tags($citation['title']), 0, 200) : null;
            $out[] = ['url' => $url, 'title' => $title];
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }
}
