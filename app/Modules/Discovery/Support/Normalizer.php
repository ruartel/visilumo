<?php

namespace App\Modules\Discovery\Support;

/**
 * Pure normalization helpers used for matching, deduplication and display.
 * Deterministic and side-effect free (unit tested).
 */
final class Normalizer
{
    /** Legal-form suffixes and filler words ignored when comparing business names. */
    private const NAME_NOISE = [
        'בע"מ', 'בעמ', "בע''מ", 'בע״מ', 'ltd', 'ltd.', 'limited', 'inc', 'inc.', 'llc', 'co', 'co.', 'company',
        'the', 'ה-',
    ];

    public static function name(?string $name): string
    {
        $name = mb_strtolower(trim((string) $name));
        $name = str_replace(['״', '׳', '`', '’', '‘', '“', '”'], ['"', "'", "'", "'", "'", '"', '"'], $name);
        $name = ' '.$name.' ';
        foreach (self::NAME_NOISE as $noise) {
            $name = str_replace(' '.$noise.' ', ' ', $name);
        }
        // Keep letters (any script) and digits; everything else becomes a space.
        $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }

    /**
     * Digits-only phone in international form without "+". Israeli local numbers
     * (leading 0) are converted to 972. Returns null for anything too short to compare.
     */
    public static function phone(?string $phone, string $countryCode = 'IL'): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if ($countryCode === 'IL' && str_starts_with($digits, '0')) {
            $digits = '972'.substr($digits, 1);
        }

        return strlen($digits) >= 7 ? $digits : null;
    }

    /** Lowercase host without "www.", from a URL or bare domain. */
    public static function domain(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $url)) {
            $url = 'https://'.$url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = strtolower(rtrim($host, '.'));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    public static function keyword(string $keyword): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($keyword)) ?? ''));
    }

    /** Free text → trimmed list of unique non-empty items (comma, newline or semicolon separated). */
    public static function list(string|array|null $value, int $max = 20, int $maxLength = 120): array
    {
        $items = is_array($value) ? $value : preg_split('/[,;\n]+/u', (string) $value);
        $out = [];
        foreach ($items ?: [] as $item) {
            $item = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $item)) ?? '');
            if ($item !== '' && ! in_array(mb_strtolower($item), array_map('mb_strtolower', $out), true)) {
                $out[] = mb_substr($item, 0, $maxLength);
            }
        }

        return array_slice($out, 0, $max);
    }

    /**
     * Similarity of two business names in [0, 1]: the better of a character-level
     * (multibyte Levenshtein) ratio and token overlap, so word order changes are tolerated.
     */
    public static function nameSimilarity(?string $a, ?string $b): float
    {
        $a = self::name($a);
        $b = self::name($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }

        $charsA = mb_str_split($a);
        $charsB = mb_str_split($b);
        $max = max(count($charsA), count($charsB));
        $levRatio = 1 - self::levenshtein($charsA, $charsB) / $max;

        $tokensA = array_unique(explode(' ', $a));
        $tokensB = array_unique(explode(' ', $b));
        $intersection = count(array_intersect($tokensA, $tokensB));
        $union = count(array_unique(array_merge($tokensA, $tokensB)));
        $jaccard = $union > 0 ? $intersection / $union : 0.0;
        // Containment: "dental demo" vs "dental demo haifa branch".
        $containment = $intersection / max(1, min(count($tokensA), count($tokensB)));

        return round(max($levRatio, $jaccard, $containment * 0.9), 4);
    }

    /** @param list<string> $a @param list<string> $b */
    private static function levenshtein(array $a, array $b): int
    {
        $n = count($b);
        $previous = range(0, $n);
        foreach ($a as $i => $charA) {
            $current = [$i + 1];
            foreach ($b as $j => $charB) {
                $current[$j + 1] = min(
                    $previous[$j + 1] + 1,
                    $current[$j] + 1,
                    $previous[$j] + ($charA === $charB ? 0 : 1),
                );
            }
            $previous = $current;
        }

        return $previous[$n];
    }
}
