<?php

namespace App\Modules\Security\Http;

use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Fetches untrusted, user-supplied URLs (customer and competitor websites) with SSRF protection:
 *
 *  - only http/https on ports 80/443, no credentials in URLs, no raw IPs, no internal host names;
 *  - DNS is resolved and every address must be public; the connection is pinned to those addresses
 *    (CURLOPT_RESOLVE), so a rebinding DNS answer cannot redirect it to an internal service;
 *  - redirects are never followed automatically: each hop is re-validated and re-pinned, up to a limit;
 *  - environment proxies are disabled so pinning cannot be bypassed;
 *  - connect/total timeouts, a compressed size limit (progress callback) and a decompressed size limit
 *    (CappedSink aborts the transfer) protect against slow or huge responses and zip bombs;
 *  - nothing is executed: the body is returned as untrusted text, and no forms are ever submitted.
 */
class SafeHttpFetcher
{
    public function __construct(private readonly UrlSafetyValidator $validator) {}

    /** @param (callable(string): bool)|null $stopAt return true to end at a redirect target without requesting it */
    public function get(string $url, ?int $maxBytes = null, string $accept = 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5', ?callable $stopAt = null): FetchResult
    {
        $config = config('visilumo.website_audit');
        $maxRedirects = (int) ($config['max_redirects'] ?? 5);
        $maxBytes ??= (int) ($config['max_decompressed_bytes'] ?? 5_000_000);
        $started = hrtime(true);
        $redirects = [];
        $current = $url;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            try {
                $ips = $this->validator->resolveSafe($current);
            } catch (UnsafeUrlException) {
                return $this->result($url, $current, null, $redirects, $started, 'unsafe_url');
            }

            $port = (int) (parse_url($current, PHP_URL_PORT) ?: (strtolower((string) parse_url($current, PHP_URL_SCHEME)) === 'https' ? 443 : 80));
            if (! in_array($port, (array) ($config['allowed_ports'] ?? [80, 443]), true)) {
                return $this->result($url, $current, null, $redirects, $started, 'unsafe_url');
            }
            $host = (string) parse_url($current, PHP_URL_HOST);
            $asciiHost = function_exists('idn_to_ascii') ? (idn_to_ascii($host) ?: $host) : $host;

            $target = $asciiHost === $host ? $current : Str::replaceFirst($host, $asciiHost, $current);

            $sink = new CappedSink($maxBytes);
            $maxTransfer = (int) ($config['max_response_bytes'] ?? 2_000_000);
            /** @var ResponseInterface|null $received set as soon as the response headers have arrived */
            $received = null;
            $truncated = false;

            try {
                // Never add 'stream' => true: it selects Guzzle's PHP stream handler, which cannot pin the
                // connection (CURLOPT_RESOLVE) and rejects the request. The sink caps the body instead.
                $received = Http::withUserAgent((string) $config['user_agent'])
                    ->withHeaders(['Accept' => $accept, 'Accept-Language' => 'he,en;q=0.8'])
                    ->connectTimeout((int) ($config['connect_timeout_seconds'] ?? 5))
                    ->timeout((int) ($config['timeout_seconds'] ?? 10))
                    ->withOptions([
                        'allow_redirects' => false,
                        'protocols' => ['http', 'https'],
                        'decode_content' => true,
                        'verify' => true,
                        'proxy' => '',
                        'sink' => StreamWrapper::getResource($sink),
                        'on_headers' => function (ResponseInterface $response) use (&$received) {
                            $received = $response;
                        },
                        // Compressed (on the wire) size limit; a non-zero return aborts the transfer.
                        'progress' => fn ($total, $downloaded) => $downloaded > $maxTransfer ? 1 : 0,
                        'curl' => [
                            CURLOPT_RESOLVE => [$asciiHost.':'.$port.':'.implode(',', array_map($this->pinnable(...), $this->ipv4First($ips)))],
                        ],
                    ])
                    ->get($target)
                    ->toPsrResponse();
            } catch (Throwable $e) {
                // Without headers the request failed. With headers the site did answer and only the body was
                // cut short (size cap, slow or broken transfer), so keep what arrived.
                if ($received === null) {
                    return $this->result($url, $current, null, $redirects, $started, $this->errorCode($e));
                }
                $truncated = true;
            }

            $status = $received->getStatusCode();
            $headers = [];
            foreach ($received->getHeaders() as $name => $values) {
                $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
            }

            if ($status >= 300 && $status < 400 && isset($headers['location'])) {
                $redirects[] = ['url' => $current, 'status' => $status];
                $next = $this->absolute($headers['location'], $current);
                if ($next === null) {
                    return $this->result($url, $current, $status, $redirects, $started, 'unsafe_url', $headers);
                }
                $current = $next;
                if ($stopAt && $stopAt($current)) {
                    return new FetchResult($url, $current, $status, $headers, '', $redirects, null, $this->ms($started));
                }

                continue;
            }

            return new FetchResult($url, $current, $status, $headers, $sink->contents(), $redirects, null, $this->ms($started), $truncated || $sink->overflowed());
        }

        return $this->result($url, $current, null, $redirects, $started, 'too_many_redirects');
    }

    /** Resolves a (possibly relative) URL against a base. Returns null for non-http(s) targets. */
    public function absolute(string $href, string $base): ?string
    {
        $href = trim($href);
        if ($href === '' || preg_match('#^(javascript|data|mailto|tel|file|ftp|vbscript):#i', $href)) {
            return null;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $parts = parse_url($base);
        if (! $parts || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        if (str_starts_with($href, '?') || str_starts_with($href, '#')) {
            return $origin.($parts['path'] ?? '/').$href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/');

        return $origin.$dir.$href;
    }

    /**
     * IPv4 first: many servers have no IPv6 route, and all addresses were validated.
     *
     * @param  non-empty-list<string>  $ips
     * @return non-empty-list<string>
     */
    private function ipv4First(array $ips): array
    {
        usort($ips, fn (string $a, string $b) => str_contains($a, ':') <=> str_contains($b, ':'));

        return $ips;
    }

    private function pinnable(string $ip): string
    {
        return str_contains($ip, ':') ? '['.$ip.']' : $ip;
    }

    /** Short code for a request that got no response. */
    private function errorCode(Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        if (! $e instanceof ConnectionException && ! str_contains($message, 'curl error')) {
            // Not a network failure: our own client refused or broke the request. That says nothing about
            // the site, so report it instead of blaming the customer's website.
            report($e);

            return 'client_error';
        }

        return match (true) {
            str_contains($message, 'ssl') || str_contains($message, 'certificate') => 'ssl_error',
            str_contains($message, 'timed out') || str_contains($message, 'timeout') => 'timeout',
            default => 'connection_error',
        };
    }

    /**
     * @param  list<array{url: string, status: int}>  $redirects
     * @param  array<string, string>  $headers
     */
    private function result(string $url, string $final, ?int $status, array $redirects, int $started, string $error, array $headers = []): FetchResult
    {
        return new FetchResult($url, $final, $status, $headers, '', $redirects, $error, $this->ms($started));
    }

    private function ms(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
