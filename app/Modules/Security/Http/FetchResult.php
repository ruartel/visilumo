<?php

namespace App\Modules\Security\Http;

/** Outcome of a SafeHttpFetcher request. Body is untrusted content. */
final readonly class FetchResult
{
    /**
     * @param  array<string, string>  $headers  lower-case header name => first value
     * @param  list<array{url: string, status: int}>  $redirects  every hop that was followed
     * @param  string|null  $error  short code: unsafe_url, ssl_error, timeout, connection_error, too_many_redirects,
     *                              client_error (our side failed; says nothing about the site)
     */
    public function __construct(
        public string $url,
        public string $finalUrl,
        public ?int $status,
        public array $headers = [],
        public string $body = '',
        public array $redirects = [],
        public ?string $error = null,
        public int $durationMs = 0,
        public bool $truncated = false,
    ) {}

    public function ok(): bool
    {
        return $this->error === null && $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    /**
     * True when the outcome does not tell whether visitors can open the page: the server answered but turned
     * our crawler away (login, bot protection, rate limit), or our own client failed.
     */
    public static function inconclusive(?int $status, ?string $error): bool
    {
        return $error === 'client_error' || in_array($status, [401, 403, 429], true);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isHtml(): bool
    {
        $type = strtolower((string) $this->header('content-type'));

        return $type === '' || str_contains($type, 'text/html') || str_contains($type, 'application/xhtml');
    }
}
