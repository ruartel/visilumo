<?php

namespace Tests\Unit;

use App\Modules\Discovery\Support\Normalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NormalizerTest extends TestCase
{
    public static function phones(): array
    {
        return [
            'local landline' => ['04-123-4567', '97241234567'],
            'local mobile' => ['050 123 4567', '972501234567'],
            'international plus' => ['+972-50-1234567', '972501234567'],
            'international 00' => ['00972501234567', '972501234567'],
            'too short' => ['123', null],
            'empty' => [null, null],
        ];
    }

    #[DataProvider('phones')]
    public function test_phone_normalization(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, Normalizer::phone($input));
    }

    public function test_domain_normalization(): void
    {
        $this->assertSame('example.com', Normalizer::domain('https://WWW.Example.com/path?q=1'));
        $this->assertSame('shop.example.com', Normalizer::domain('shop.example.com'));
        $this->assertNull(Normalizer::domain(''));
        $this->assertNull(Normalizer::domain(null));
    }

    public function test_name_normalization_drops_legal_suffixes_and_punctuation(): void
    {
        $this->assertSame('סטודיו דוגמה', Normalizer::name('סטודיו דוגמה בע"מ'));
        $this->assertSame('סטודיו דוגמה', Normalizer::name('סטודיו דוגמה בע״מ'));
        $this->assertSame('acme dental', Normalizer::name('ACME Dental, Ltd.'));
    }

    public function test_name_similarity(): void
    {
        $this->assertSame(1.0, Normalizer::nameSimilarity('Acme Dental Ltd', 'acme dental'));
        $this->assertGreaterThan(0.8, Normalizer::nameSimilarity('Dental Acme', 'Acme Dental'));
        $this->assertGreaterThan(0.8, Normalizer::nameSimilarity('מרפאת שיניים דוגמה', 'מרפאת שיניים דוגמא'));
        $this->assertLessThan(0.5, Normalizer::nameSimilarity('Acme Dental', 'Pizza Napoli'));
        $this->assertSame(0.0, Normalizer::nameSimilarity('', 'Acme'));
    }

    public function test_list_parsing_trims_dedupes_and_caps(): void
    {
        $this->assertSame(['חיפה', 'קריות'], Normalizer::list(' חיפה, קריות ,חיפה,,'));
        $this->assertCount(2, Normalizer::list('a,b,c', max: 2));
    }
}
