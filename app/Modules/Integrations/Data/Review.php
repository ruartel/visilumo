<?php

namespace App\Modules\Integrations\Data;

use DateTimeImmutable;

final readonly class Review
{
    public function __construct(
        public int $rating,
        public ?string $text,
        public ?string $authorName,
        public ?DateTimeImmutable $publishedAt,
        public ?string $language = null,
    ) {}
}
