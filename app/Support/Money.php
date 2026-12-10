<?php

namespace App\Support;

/** Formatting helper. Amounts are always integers in minor units (agorot for ILS). */
final class Money
{
    public static function format(int $amountMinor, string $currency = 'ILS', ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $major = $amountMinor / 100;

        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($locale === 'he' ? 'he_IL' : 'en_IL', \NumberFormatter::CURRENCY);
            $formatted = $formatter->formatCurrency($major, $currency);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        $symbol = $currency === 'ILS' ? '₪' : $currency.' ';

        return $symbol.number_format($major, $major == floor($major) ? 0 : 2);
    }

    public static function toMinor(string|int|float $major): int
    {
        return (int) round(((float) $major) * 100);
    }
}
