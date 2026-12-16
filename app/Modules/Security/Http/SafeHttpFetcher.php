<?php

namespace App\Modules\Security\Http;

use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches untrusted, user-supplied URLs (customer and competitor websites) with SSRF protection:
 *
 *  - only http/https on ports 80/443, no credentials in URLs, no raw IPs, no internal host names;
 *  - DNS is resolved and every address must be public; the connection is pinned to those addresses
 *    (CURLOPT_RESOLVE), so a rebinding DNS answer cannot redirect it to an internal service;
 *  - redirects are never followed automatically: each hop is re-validated and re-pinned, up to a limit;
 *  - environment proxies are disabled so pinning cannot be bypassed;
 *  - connect/total timeouts, a compressed size limit (CURLOPT_MAXFILESIZE) and a decompressed size limit
 *    (the body is read in chunks and cut off) protect against slow or huge responses and zip bombs;
 *  - nothing is executed: the body is returned as untrusted text, and no forms are ever submitted.
 */
class SafeHttpFetcher
{
    public function __construct(private readonly UrlSafetyValidator $validator) {}

    public function get(string $url, ?int $maxBytes = null, string $accept = 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5'): FetchResult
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

            try {
                $response = Http::withUserAgent((string) $config['user_agent'])
                    ->withHeaders(['Accept' => $accept, 'Accept-Language' => 'he,en;q=0.8'])
                    ->connectTimeout((int) ($config['connect_timeout_seconds'] ?? 5))
                    ->timeout((int) ($config['timeout_seconds'] ?? 10))
                    ->withOptions([
                        'allow_redirects' => false,
                        'stream' => true,
                        'decode_content' => true,
                        'verify' => true,
                        'proxy' => '',
                        'curl' => [
                            CURLOPT_RESOLVE => [$asciiHost.':'.$port.':'.$this->pinnable($ips[0])],
                            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                            CURLOPT_MAXFILESIZE => (int) ($config['max_response_bytes'] ?? 2_000_000),
                        ],
                    ])
                    ->get($current);
            } catch (ConnectionException $e) {
                return $this->result($url, $current, null, $redirects, $started, $this->connectionError($e));
            } catch (Throwable) {
                return $this->result($url, $current, null, $redirects, $started, 'connection_error');
            }

            $status = $response->status();
            $headers = [];
            foreach ($response->headers() as $name => $values) {
                $headers[strtolower($name)] = is_array($values) ? (string) ($values[0] ?? '') : (string) $values;
            }

            if ($status >= 300 && $status < 400 && isset($headers['location'])) {
                $redirects[] = ['url' => $current, 'status' => $status];
                $next = $this->absolute($headers['location'], $current);
                if ($next === null) {
                    return $this->result($url, $current, $status, $redirects, $started, 'unsafe_url', $headers);
                }
                $current = $next;

                continue;
            }

            [$body, $truncated] = $this->readBody($response->toPsrResponse()->getBody(), $maxBytes);

            return new FetchResult($url, $current, $status, $headers, $body, $redirects, null, $this->ms($started), $truncated);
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

    /** @return array{0: string, 1: bool} */
    private function readBody($stream, int $maxBytes): array
    {
        $body = '';
        $truncated = false;
        try {
            while (! $stream->eof()) {
                $chunk = $stream->read(8192);
                if ($chunk === '') {
                    break;
                }
                $body .= $chunk;
                if (strlen($body) > $maxBytes) {
                    $body = substr($body, 0, $maxBytes);
                    $truncated = true;
                    break;
                }
            }
        } catch (Throwable) {
            $truncated = true;
        } finally {
            $stream->close();
        }

        return [$body, $truncated];
    }

    private function pinnable(string $ip): string
    {
        return str_contains($ip, ':') ? '['.$ip.']' : $ip;
    }

    private function connectionError(ConnectionException $e): string
    {
        $message = strtolower($e->getMessage());

        return match (true) {
            str_contains($message, 'ssl') || str_contains($message, 'certificate') => 'ssl_error',
            str_contains($message, 'timed out') || str_contains($message, 'timeout') => 'timeout',
            str_contains($message, 'maximum file size') || str_contains($message, 'filesize') => 'too_large',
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
