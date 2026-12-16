<?php

namespace App\Modules\Businesses\Data;

use App\Enums\KeywordIntent;

/** A keyword to track. Volume/difficulty are intentionally absent: no reliable source is connected (no fabricated data). */
final readonly class KeywordData
{
    public const DEVICES = ['mobile', 'desktop'];

    public const PRIORITIES = [1, 2, 3];

    public function __construct(
        public string $keyword,
        public KeywordIntent $intent = KeywordIntent::Local,
        public string $device = 'mobile',
        public int $priority = 2,
        public ?string $location = null,
        public ?string $locale = null,
        public string $source = 'user',
    ) {}
}
