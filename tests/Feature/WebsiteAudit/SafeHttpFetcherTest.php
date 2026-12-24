<?php

namespace Tests\Feature\WebsiteAudit;

use App\Enums\AuditCheckStatus;
use App\Modules\Integrations\Data\WebsiteAuditReport;
use App\Modules\Integrations\Data\WebsiteAuditRequest;
use App\Modules\Integrations\Providers\NativeWebsiteAuditProvider;
use App\Modules\Security\Http\FetchResult;
use App\Modules\Security\Http\SafeHttpFetcher;
use App\Modules\Security\UrlSafetyValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Runs the fetcher over a real socket. Http::fake() skips Guzzle's handlers, so it cannot notice request
 * options that the real handler rejects.
 */
class SafeHttpFetcherTest extends TestCase
{
    use RefreshDatabase;

    private static ?Process $server = null;

    private static int $port;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        self::$server = new Process([PHP_BINARY, '-S', '127.0.0.1:'.self::$port, __DIR__.'/../../Fixtures/website-server.php']);
        self::$server->start();
        for ($i = 0; $i < 100; $i++) {
            if ($connection = @fsockopen('127.0.0.1', self::$port, $code, $message, 0.1)) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }
        self::fail('The fixture web server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop(0);
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['visilumo.website_audit.allowed_ports' => [80, 443, self::$port]]);
    }

    /** Pins every host name to the local fixture server (which the real validator rightly refuses). */
    private function validator(): UrlSafetyValidator
    {
        return new class extends UrlSafetyValidator
        {
            public function validate(string $url): ?string
            {
                return null;
            }

            public function resolveSafe(string $url): array
            {
                return ['::1', '127.0.0.1'];
            }
        };
    }

    private function fetch(string $path, ?int $maxBytes = null, string $host = 'clinic.example.com'): FetchResult
    {
        return (new SafeHttpFetcher($this->validator()))->get("http://{$host}:".self::$port.$path, $maxBytes);
    }

    private function audit(string $host = 'clinic.example.com'): WebsiteAuditReport
    {
        $this->app->instance(UrlSafetyValidator::class, $this->validator());

        return app(NativeWebsiteAuditProvider::class)
            ->audit(new WebsiteAuditRequest(url: "http://{$host}:".self::$port.'/', maxPages: 1, maxDepth: 1));
    }

    private function httpStatusCheck(WebsiteAuditReport $report): AuditCheckStatus
    {
        return collect($report->checks)->firstWhere('key', 'http_status')->status;
    }

    public function test_a_live_page_is_fetched_from_the_pinned_address(): void
    {
        $result = $this->fetch('/');

        $this->assertNull($result->error);
        $this->assertSame(200, $result->status);
        $this->assertStringContainsString('<title>', $result->body);
        $this->assertSame('text/html; charset=utf-8', strtolower((string) $result->header('Content-Type')));
        $this->assertFalse($result->truncated);
    }

    public function test_hebrew_host_names_are_pinned_by_their_ascii_name(): void
    {
        $this->assertSame(200, $this->fetch('/', host: 'מרפאה.example.com')->status);
    }

    public function test_redirects_are_followed_and_recorded(): void
    {
        $result = $this->fetch('/redirect');

        $this->assertTrue($result->ok());
        $this->assertStringEndsWith('/landing', $result->finalUrl);
        $this->assertCount(1, $result->redirects);
    }

    public function test_compressed_pages_are_decoded(): void
    {
        $this->assertStringContainsString('<title>', $this->fetch('/gzip')->body);
    }

    public function test_oversized_bodies_are_cut_off_but_still_count_as_loaded(): void
    {
        $result = $this->fetch('/large', 10_000);

        $this->assertTrue($result->ok());
        $this->assertTrue($result->truncated);
        $this->assertSame(10_000, strlen($result->body));

        config(['visilumo.website_audit.max_response_bytes' => 50_000]);
        $result = $this->fetch('/large');

        $this->assertTrue($result->ok());
        $this->assertTrue($result->truncated);
        $this->assertLessThan(3_000_000, strlen($result->body));
    }

    public function test_the_decompressed_size_is_capped(): void
    {
        $result = $this->fetch('/bomb', 100_000);

        $this->assertTrue($result->truncated);
        $this->assertSame(100_000, strlen($result->body));
    }

    public function test_a_refused_connection_is_a_connection_error(): void
    {
        config(['visilumo.website_audit.allowed_ports' => [1]]);

        $result = (new SafeHttpFetcher($this->validator()))->get('http://clinic.example.com:1/');

        $this->assertSame('connection_error', $result->error);
        $this->assertNull($result->status);
    }

    public function test_an_audit_of_a_live_site_passes_the_homepage_check(): void
    {
        $report = $this->audit();

        $this->assertSame('completed', $report->status);
        $this->assertSame(AuditCheckStatus::Pass, $this->httpStatusCheck($report));
    }

    public function test_a_server_error_still_fails_the_homepage_check(): void
    {
        $this->assertSame(AuditCheckStatus::Fail, $this->httpStatusCheck($this->audit('error.example.com')));
    }

    public function test_a_site_that_blocks_our_crawler_is_not_reported_as_down(): void
    {
        $report = $this->audit('forbidden.example.com');

        $this->assertSame(AuditCheckStatus::NotCollected, $this->httpStatusCheck($report));
        $this->assertNotSame(AuditCheckStatus::Fail, collect($report->checks)->firstWhere('key', 'broken_internal_links')->status);
    }

    public function test_a_failure_in_our_own_client_is_reported_and_not_blamed_on_the_site(): void
    {
        Exceptions::fake();
        Http::fake(fn () => throw new InvalidArgumentException('Unsupported request option.'));

        $report = $this->audit();

        $this->assertSame('client_error', $report->error);
        $this->assertSame(AuditCheckStatus::NotCollected, $this->httpStatusCheck($report));
        Exceptions::assertReported(InvalidArgumentException::class);
    }
}
