<?php

namespace App\Modules\Discovery;

use App\Modules\Discovery\Data\ListingQuery;
use App\Modules\Discovery\Exceptions\DiscoveryUnavailable;
use App\Modules\Security\Http\SafeHttpFetcher;

/**
 * Turns the listing search box into a query: free text (name, address, phone), a place ID, or a Google Maps link.
 * Links are only read for the name, point and place ID they contain. Short links are resolved from their redirect;
 * the Google page itself is never requested or parsed.
 */
class ListingQueryParser
{
    private const PLACE_ID = '(?:ChIJ|GhIJ|Ei)[A-Za-z0-9_-]{16,295}';

    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl', 'g.page', 'g.co', 'share.google'];

    public function __construct(private readonly SafeHttpFetcher $fetcher) {}

    /** @throws DiscoveryUnavailable when a link does not identify a place */
    public function parse(string $input): ListingQuery
    {
        $input = trim($input);
        if (preg_match('/^'.self::PLACE_ID.'$/', $input)) {
            return new ListingQuery(placeId: $input);
        }

        // Phones share sheets often add the name before the link.
        if (! preg_match('#(?:https?://|(?:maps\.app\.)?goo\.gl/|(?:www\.|maps\.)google\.|g\.page/|share\.google/)\S+#iu', $input, $m)) {
            return new ListingQuery(text: $this->text($input));
        }

        $url = preg_match('#^https?://#i', $m[0]) ? $m[0] : 'https://'.$m[0];
        if ($this->isShort($url)) {
            $url = $this->fetcher->get($url, maxBytes: 10_000, stopAt: fn (string $next) => ! $this->isShort($next))->finalUrl;
        }

        $query = $this->isGoogle($url) ? $this->fromGoogleUrl($url) : new ListingQuery;
        if ($query->isEmpty()) {
            throw DiscoveryUnavailable::linkNotRecognized();
        }

        return $query;
    }

    private function fromGoogleUrl(string $url, bool $nested = false): ListingQuery
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $param = fn (string $key) => is_string($params[$key] ?? null) ? $params[$key] : null;

        // Cookie consent page: the real link is in "continue".
        if (! $nested && ($continue = $param('continue')) && $this->isGoogle($continue)) {
            return $this->fromGoogleUrl($continue, nested: true);
        }

        $decoded = rawurldecode($url);
        if (preg_match('/(?:place_id[:=]|!19s)('.self::PLACE_ID.')/', $decoded, $m)) {
            return new ListingQuery(placeId: $m[1]);
        }

        $text = preg_match('#/maps/(?:place|search)/([^/?@]+)#', (string) parse_url($url, PHP_URL_PATH), $m)
            ? urldecode($m[1])
            : ($param('q') ?? $param('query'));

        // The pin (!3d!4d) is more exact than the map centre (@lat,lng).
        $point = preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $decoded, $p) || preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $decoded, $p)
            ? [(float) $p[1], (float) $p[2]] : [null, null];
        if ($point[0] !== null && (abs($point[0]) > 90 || abs($point[1]) > 180)) {
            $point = [null, null];
        }

        return new ListingQuery(text: $this->text($text), latitude: $point[0], longitude: $point[1]);
    }

    /** Null for empty text and bare coordinates, which text search does not support. */
    private function text(?string $text): ?string
    {
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)) ?? ''), 0, 250);

        return $text === '' || preg_match('/^-?\d+\.\d+\s*,\s*-?\d+\.\d+$/', $text) ? null : $text;
    }

    private function isShort(string $url): bool
    {
        return in_array($this->host($url), self::SHORT_HOSTS, true);
    }

    private function isGoogle(string $url): bool
    {
        return (bool) preg_match('/(?:^|\.)google\.(?:com|[a-z]{2}|com?\.[a-z]{2})$/', $this->host($url));
    }

    private function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }
}
