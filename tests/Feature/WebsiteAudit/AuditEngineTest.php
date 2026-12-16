<?php

namespace Tests\Feature\WebsiteAudit;

use App\Enums\AuditCheckStatus;
use App\Modules\Security\Http\SafeHttpFetcher;
use App\Modules\Security\UrlSafetyValidator;
use App\Modules\WebsiteAudit\AuditCheckRunner;
use App\Modules\WebsiteAudit\HtmlPageAnalyzer;
use App\Modules\WebsiteAudit\RobotsTxt;
use App\Modules\WebsiteAudit\WebsiteAuditScorer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditEngineTest extends TestCase
{
    private const HTML = <<<'HTML'
        <!doctype html>
        <html lang="he" dir="rtl"><head>
          <title>מרפאת שיניים בחיפה</title>
          <meta name="description" content="טיפולי שיניים בחיפה">
          <meta name="viewport" content="width=device-width">
          <link rel="canonical" href="/">
          <meta property="og:title" content="מרפאה">
          <script type="application/ld+json">{"@context":"https://schema.org","@type":"Dentist","address":{"@type":"PostalAddress"}}</script>
          <script>alert('never executed')</script>
        </head><body>
          <h1>מרפאת שיניים</h1><h2>שירותים</h2><h4>skip</h4>
          <img src="/a.jpg" alt="מרפאה"><img src="http://cdn.example.com/b.jpg">
          <a href="tel:04-1234567">התקשרו</a>
          <a href="https://wa.me/972412345678">WhatsApp</a>
          <a href="/contact">צור קשר</a>
          <a href="https://www.facebook.com/clinic">Facebook</a>
          <form><input type="email" name="email"><textarea></textarea><button>שלח</button></form>
        </body></html>
        HTML;

    private function analyzer(): HtmlPageAnalyzer
    {
        return new HtmlPageAnalyzer(new SafeHttpFetcher(new UrlSafetyValidator(fn () => ['93.184.216.34'])));
    }

    public function test_analyzer_extracts_onpage_and_conversion_signals_without_personal_data(): void
    {
        $a = $this->analyzer()->analyze(self::HTML, 'https://clinic.example.com/');

        $this->assertSame('מרפאת שיניים בחיפה', $a['title']);
        $this->assertSame(1, $a['h1_count']);
        $this->assertSame('https://clinic.example.com/', $a['canonical']);
        $this->assertSame('he', $a['lang']);
        $this->assertTrue($a['has_viewport']);
        $this->assertSame(2, $a['images']);
        $this->assertSame(1, $a['images_missing_alt']);
        $this->assertSame(1, $a['mixed_content_count']);
        $this->assertSame(1, $a['tel_links']);
        $this->assertTrue($a['has_phone']);
        $this->assertGreaterThan(0, $a['whatsapp']);
        $this->assertTrue($a['contact_form']);
        $this->assertContains('Dentist', $a['structured_data']);
        $this->assertContains('https://clinic.example.com/contact', $a['internal_links']);
        // Contact details are reduced to booleans/counts: the phone number itself is not stored.
        $this->assertStringNotContainsString('1234567', json_encode($a));
    }

    public function test_robots_txt_longest_match_and_wildcards(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow: /private\nAllow: /private/public\nDisallow: /*.pdf$\n\nUser-agent: VisilumoBot\nDisallow: /no-bots\n\nSitemap: https://clinic.example.com/sitemap.xml");

        $this->assertTrue($robots->allows('/'));
        $this->assertTrue($robots->allows('/private'), 'Our own group replaces the * group.');
        $this->assertFalse($robots->allows('/no-bots/page'));
        $this->assertSame(['https://clinic.example.com/sitemap.xml'], $robots->sitemaps);

        $generic = new RobotsTxt("User-agent: *\nDisallow: /private\nAllow: /private/public\nDisallow: /*.pdf$");
        $this->assertFalse($generic->allows('/private/x'));
        $this->assertTrue($generic->allows('/private/public/x'), 'Longest match wins.');
        $this->assertFalse($generic->allows('/files/a.pdf'));
        $this->assertTrue($generic->allows('/files/a.pdf?x=1'));
    }

    public function test_checks_and_scores_treat_unknowns_as_not_collected(): void
    {
        $page = ['url' => 'https://clinic.example.com/', 'status' => 200, 'redirects' => 0, 'depth' => 0,
            'analysis' => $this->analyzer()->analyze(self::HTML, 'https://clinic.example.com/')];
        $site = ['https' => true, 'ssl_valid' => true, 'http_redirects_to_https' => null, 'robots_status' => 'missing',
            'robots_allows_home' => true, 'sitemap_status' => null, 'links' => null];

        $checks = collect(app(AuditCheckRunner::class)->run($site, [$page]))->keyBy('key');

        $this->assertSame(AuditCheckStatus::Pass, $checks['https']->status);
        $this->assertSame(AuditCheckStatus::NotCollected, $checks['sitemap']->status, 'Unknown is not a failure.');
        $this->assertSame(AuditCheckStatus::NotCollected, $checks['http_to_https_redirect']->status);
        $this->assertSame(AuditCheckStatus::Warn, $checks['robots_txt']->status);
        $this->assertSame(AuditCheckStatus::Fail, $checks['mixed_content']->status);
        $this->assertSame(AuditCheckStatus::Pass, $checks['click_to_call']->status);
        $this->assertSame(AuditCheckStatus::Pass, $checks['whatsapp']->status);

        $scores = app(WebsiteAuditScorer::class)->scores($checks->values()->all());
        foreach (['technical', 'onpage', 'conversion'] as $section) {
            $this->assertIsInt($scores[$section]);
            $this->assertGreaterThanOrEqual(0, $scores[$section]);
            $this->assertLessThanOrEqual(100, $scores[$section]);
        }
    }

    public static function unsafeUrls(): array
    {
        return [
            ['http://127.0.0.1/'], ['http://localhost/'], ['http://[::1]/'], ['http://169.254.169.254/latest/meta-data/'],
            ['http://10.0.0.5/'], ['http://printer.local/'], ['file:///etc/passwd'], ['gopher://example.com/'],
            ['https://user:pass@example.com/'], ['https://example.com:8080/'], ['http://0x7f000001/'], ['http://intranet/'],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function test_fetcher_refuses_unsafe_targets_before_connecting(string $url): void
    {
        $fetcher = new SafeHttpFetcher(new UrlSafetyValidator(fn () => ['10.0.0.1']));

        $result = $fetcher->get($url);

        $this->assertSame('unsafe_url', $result->error);
        $this->assertNull($result->status);
    }

    public function test_dns_rebinding_to_a_private_address_is_refused(): void
    {
        $fetcher = new SafeHttpFetcher(new UrlSafetyValidator(fn () => ['192.168.1.10']));

        $this->assertSame('unsafe_url', $fetcher->get('https://rebind.example.com/')->error);
    }

    public static function blockedIps(): array
    {
        return [['::ffff:127.0.0.1'], ['64:ff9b::a00:1'], ['2001:db8::1'], ['224.0.0.1'], ['198.18.0.1'], ['192.0.2.1'], ['255.255.255.255']];
    }

    #[DataProvider('blockedIps')]
    public function test_special_purpose_addresses_are_not_public(string $ip): void
    {
        $this->assertFalse((new UrlSafetyValidator)->isPublicIp($ip));
    }

    public function test_relative_links_resolve_against_the_page(): void
    {
        $fetcher = new SafeHttpFetcher(new UrlSafetyValidator);
        $this->assertSame('https://a.example.com/x/y', $fetcher->absolute('y', 'https://a.example.com/x/z'));
        $this->assertSame('https://a.example.com/q', $fetcher->absolute('/q', 'https://a.example.com/x/z'));
        $this->assertNull($fetcher->absolute('javascript:alert(1)', 'https://a.example.com/'));
    }
}
