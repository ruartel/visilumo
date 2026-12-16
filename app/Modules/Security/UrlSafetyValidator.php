<?php

namespace App\Modules\Security;

/**
 * SSRF protection for user-supplied URLs (business websites, competitors).
 *
 * validate() is used at input time. Before any server-side fetch, callers must
 * call assertSafeToFetch(), which also resolves DNS and rejects private,
 * loopback, link-local and reserved addresses. Redirect targets must be
 * re-validated with assertSafeToFetch() on every hop.
 */
class UrlSafetyValidator
{
    private const ALLOWED_SCHEMES = ['http', 'https'];

    private const ALLOWED_PORTS = [null, 80, 443];

    private const BLOCKED_HOST_SUFFIXES = ['.local', '.localhost', '.internal', '.lan', '.home', '.corp', '.intranet'];

    /** @var (callable(string): list<string>)|null */
    private $resolver;

    /** @param (callable(string): list<string>)|null $resolver Injected for tests. */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver;
    }

    /** Returns null when valid, or a translation key describing the problem. */
    public function validate(string $url): ?string
    {
        if (mb_strlen($url) > 2048) {
            return 'validation.safe_url.too_long';
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return 'validation.safe_url.invalid';
        }

        if (! in_array(strtolower($parts['scheme']), self::ALLOWED_SCHEMES, true)) {
            return 'validation.safe_url.scheme';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'validation.safe_url.credentials';
        }

        if (! in_array($parts['port'] ?? null, self::ALLOWED_PORTS, true)) {
            return 'validation.safe_url.port';
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if ($host === 'localhost' || (! str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === false)) {
            return 'validation.safe_url.host';
        }

        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return 'validation.safe_url.host';
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            // Raw IP addresses are rejected entirely: real businesses use domain names.
            return 'validation.safe_url.ip';
        }

        // Hostname must be a valid DNS name (IDN allowed).
        $ascii = function_exists('idn_to_ascii') ? (idn_to_ascii($host) ?: $host) : $host;
        if (filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return 'validation.safe_url.invalid';
        }

        return null;
    }

    public function isSafe(string $url): bool
    {
        return $this->validate($url) === null;
    }

    /**
     * Full check before an outbound request: syntactic validation plus DNS resolution.
     *
     * @throws UnsafeUrlException
     */
    public function assertSafeToFetch(string $url): void
    {
        $this->resolveSafe($url);
    }

    /**
     * Validates the URL and returns the resolved public IPs. Callers that fetch must connect ONLY to these
     * addresses (DNS pinning) so a second, different DNS answer cannot redirect the request (DNS rebinding).
     *
     * @return non-empty-list<string>
     *
     * @throws UnsafeUrlException
     */
    public function resolveSafe(string $url): array
    {
        if ($error = $this->validate($url)) {
            throw new UnsafeUrlException($error);
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        if (function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host) ?: $host;
        }
        $ips = $this->resolve($host);

        if ($ips === []) {
            throw new UnsafeUrlException('validation.safe_url.unresolvable');
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new UnsafeUrlException('validation.safe_url.private_network');
            }
        }

        return array_values($ips);
    }

    public function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return ! $this->inCidr6($ip, self::BLOCKED_IPV6);
        }

        // Ranges not covered by the PHP flags on all versions (CGNAT, IETF, benchmarking, link-local incl.
        // cloud metadata 169.254.169.254, documentation, multicast, broadcast).
        return ! $this->inCidr($ip, [
            '0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '192.0.2.0/24',
            '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        ]);
    }

    /**
     * IPv6 ranges that are not public unicast or that can embed/translate to IPv4 private addresses.
     */
    private const BLOCKED_IPV6 = [
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32',
        '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** @param list<string> $cidrs */
    private function inCidr6(string $ip, array $cidrs): bool
    {
        $bin = inet_pton($ip);
        if ($bin === false) {
            return true;
        }
        foreach ($cidrs as $cidr) {
            [$subnet, $bits] = explode('/', $cidr);
            $net = inet_pton($subnet);
            $bits = (int) $bits;
            $bytes = intdiv($bits, 8);
            if (substr($bin, 0, $bytes) !== substr($net, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0 || ((ord($bin[$bytes]) ^ ord($net[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function resolve(string $host): array
    {
        if ($this->resolver) {
            return ($this->resolver)($host);
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(
            fn (array $r) => $r['ip'] ?? $r['ipv6'] ?? null,
            $records,
        )));
    }

    /** @param list<string> $cidrs */
    private function inCidr(string $ip, array $cidrs): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $ipLong = ip2long($ip);
        foreach ($cidrs as $cidr) {
            [$subnet, $bits] = explode('/', $cidr);
            $mask = -1 << (32 - (int) $bits);
            if (($ipLong & $mask) === (ip2long($subnet) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
