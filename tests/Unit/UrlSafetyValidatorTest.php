<?php

namespace Tests\Unit;

use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UrlSafetyValidatorTest extends TestCase
{
    public function test_public_https_domain_is_valid(): void
    {
        $validator = new UrlSafetyValidator;
        $this->assertTrue($validator->isSafe('https://www.example.co.il/path?q=1'));
        $this->assertTrue($validator->isSafe('https://קפה.example.com/'));
    }

    public static function privateIps(): array
    {
        return [['127.0.0.1'], ['10.1.2.3'], ['172.16.5.4'], ['192.168.1.1'], ['169.254.169.254'], ['100.64.0.1'], ['0.0.0.0'], ['::1'], ['fc00::1'], ['fe80::1']];
    }

    #[DataProvider('privateIps')]
    public function test_dns_resolving_to_private_address_is_blocked_before_fetch(string $ip): void
    {
        $validator = new UrlSafetyValidator(fn () => [$ip]);

        $this->expectException(UnsafeUrlException::class);
        $validator->assertSafeToFetch('https://rebind.example.com/');
    }

    public function test_dns_resolving_to_public_address_is_allowed(): void
    {
        $validator = new UrlSafetyValidator(fn () => ['93.184.216.34']);
        $validator->assertSafeToFetch('https://example.com/');
        $this->assertTrue(true);
    }

    public function test_mixed_public_and_private_records_are_blocked(): void
    {
        $validator = new UrlSafetyValidator(fn () => ['93.184.216.34', '10.0.0.1']);

        $this->expectException(UnsafeUrlException::class);
        $validator->assertSafeToFetch('https://example.com/');
    }

    public function test_unresolvable_host_is_blocked(): void
    {
        $validator = new UrlSafetyValidator(fn () => []);

        $this->expectException(UnsafeUrlException::class);
        $validator->assertSafeToFetch('https://nothing.example.com/');
    }
}
