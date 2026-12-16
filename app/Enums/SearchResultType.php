<?php

namespace App\Enums;

/** Result blocks are ranked independently and must never be merged into one ranking. */
enum SearchResultType: string
{
    case Organic = 'organic';
    case Paid = 'paid';
    case LocalPack = 'local_pack';

    public function label(): string
    {
        return __('search.types.'.$this->value);
    }
}
