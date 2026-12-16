<?php

namespace App\Enums;

enum KeywordIntent: string
{
    case Branded = 'branded';
    case Local = 'local';
    case Commercial = 'commercial';
    case Informational = 'informational';
    case Service = 'service';

    public function label(): string
    {
        return __('keywords.intent.'.$this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
