<?php

namespace App\Modules\WebsiteAudit;

use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Security\Http\FetchResult;
use App\Modules\Security\Http\SafeHttpFetcher;

/**
 * Breadth-first crawl of one website within page, depth and time limits. Same host only, HTML only,
 * robots.txt respected, nothing executed or submitted. Every request goes through SafeHttpFetcher.
 */
class WebsiteCrawler
{
    private const SKIP_EXTENSIONS = '/\.(pdf|jpe?g|png|gif|webp|svg|ico|css|js|zip|rar|docx?|xlsx?|pptx?|mp4|mp3|avi|mov|woff2?|ttf|xml|json)$/i';

    public function __construct(
        private readonly SafeHttpFetcher $fetcher,
        private readonly HtmlPageAnalyzer $analyzer,
    ) {}

    /**
     * @param  FetchResult  $home  already fetched homepage
     * @return list<array<string, mixed>>
     */
    public function crawl(FetchResult $home, int $maxPages, int $maxDepth, ?RobotsTxt $robots, float $deadline): array
    {
        $host = Normalizer::domain($home->finalUrl);
        $pages = [$this->page($home, 0)];
        $seen = [$this->key($home->url) => true, $this->key($home->finalUrl) => true];
        $queue = [];
        foreach ($pages[0]['analysis']['internal_links'] ?? [] as $link) {
            $queue[] = [$link, 1];
        }

        while ($queue !== [] && count($pages) < $maxPages && microtime(true) < $deadline) {
            [$url, $depth] = array_shift($queue);
            $key = $this->key($url);
            if (isset($seen[$key]) || $depth > $maxDepth || preg_match(self::SKIP_EXTENSIONS, (string) parse_url($url, PHP_URL_PATH))) {
                continue;
            }
            $seen[$key] = true;

            if (Normalizer::domain($url) !== $host) {
                continue;
            }
            $path = (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? '?'.$q : '');
            if ($robots && ! $robots->allows($path)) {
                continue;
            }

            $page = $this->page($this->fetcher->get($url), $depth);
            $pages[] = $page;
            foreach ($page['analysis']['internal_links'] ?? [] as $link) {
                if (! isset($seen[$this->key($link)])) {
                    $queue[] = [$link, $depth + 1];
                }
            }
        }

        return $pages;
    }

    /**
     * Checks internal links that were found but not crawled. Returns broken links (status >= 400 or unreachable).
     *
     * @param  list<array<string, mixed>>  $pages
     * @return array{checked: int, broken: list<array{url: string, status: int|null}>}
     */
    public function checkLinks(array $pages, int $limit, ?RobotsTxt $robots, float $deadline): array
    {
        $crawled = [];
        $broken = [];
        foreach ($pages as $page) {
            $crawled[$this->key($page['url'])] = true;
            if (($page['status'] ?? 0) >= 400 && ! FetchResult::inconclusive($page['status'], $page['error'] ?? null)) {
                $broken[] = ['url' => $page['url'], 'status' => $page['status']];
            }
        }

        $candidates = [];
        foreach ($pages as $page) {
            foreach ($page['analysis']['internal_links'] ?? [] as $link) {
                $key = $this->key($link);
                if (! isset($crawled[$key]) && ! isset($candidates[$key]) && ! preg_match(self::SKIP_EXTENSIONS, (string) parse_url($link, PHP_URL_PATH))) {
                    $candidates[$key] = $link;
                }
            }
        }

        $checked = count($pages);
        foreach (array_slice(array_values($candidates), 0, $limit) as $link) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $path = parse_url($link, PHP_URL_PATH) ?: '/';
            if ($robots && ! $robots->allows($path)) {
                continue;
            }
            $result = $this->fetcher->get($link, 2048);
            $checked++;
            if ($result->error === 'unsafe_url' || FetchResult::inconclusive($result->status, $result->error)) {
                continue;
            }
            if ($result->error !== null || ($result->status ?? 0) >= 400) {
                $broken[] = ['url' => mb_substr($link, 0, 300), 'status' => $result->status];
            }
        }

        return ['checked' => $checked, 'broken' => array_slice($broken, 0, 20)];
    }

    /** @return array<string, mixed> */
    public function page(FetchResult $result, int $depth): array
    {
        $analysis = null;
        if ($result->ok() && $result->isHtml() && $result->body !== '') {
            $analysis = $this->analyzer->analyze($result->body, $result->finalUrl);
        }

        return [
            'url' => mb_substr($result->url, 0, 2048),
            'final_url' => mb_substr($result->finalUrl, 0, 2048),
            'depth' => $depth,
            'status' => $result->status,
            'content_type' => $result->header('content-type') ? mb_substr((string) $result->header('content-type'), 0, 100) : null,
            'x_robots_tag' => $result->header('x-robots-tag'),
            'response_ms' => $result->durationMs,
            'bytes' => strlen($result->body),
            'truncated' => $result->truncated,
            'redirects' => count($result->redirects),
            'error' => $result->error,
            'analysis' => $analysis,
        ];
    }

    private function key(string $url): string
    {
        $url = preg_replace('/#.*$/', '', strtolower($url)) ?? $url;

        return rtrim(preg_replace('#^https?://(www\.)?#', '', $url) ?? $url, '/');
    }
}
