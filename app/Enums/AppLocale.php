<?php

namespace App\Enums;

enum AppLocale: string
{
    case Hebrew = 'he';
    case English = 'en';

    public function direction(): string
    {
        return $this === self::Hebrew ? 'rtl' : 'ltr';
    }

    public function nativeName(): string
    {
        return match ($this) {
            self::Hebrew => 'עברית',
            self::English => 'English',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $l) => $l->value, self::cases());
    }
}
