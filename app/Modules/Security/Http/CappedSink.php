<?php

namespace App\Modules\Security\Http;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * Response sink that keeps at most $maxBytes. Once the cap is reached it accepts no more data, which makes
 * the HTTP client abort the transfer instead of downloading (or decompressing) the rest.
 */
final class CappedSink implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;

    private string $contents = '';

    private bool $overflowed = false;

    public function __construct(private readonly int $maxBytes)
    {
        $this->stream = Utils::streamFor('');
    }

    public function write(string $string): int
    {
        $accepted = substr($string, 0, max(0, $this->maxBytes - strlen($this->contents)));
        $this->overflowed = $this->overflowed || strlen($accepted) < strlen($string);
        $this->contents .= $accepted;

        return strlen($accepted);
    }

    public function contents(): string
    {
        return $this->contents;
    }

    public function overflowed(): bool
    {
        return $this->overflowed;
    }
}
