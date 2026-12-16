<?php

namespace App\Modules\Integrations\Data;

use DateTimeImmutable;

/** A review sample. Display it with its author attribution as the provider's terms require. */
final readonly class Review
{
    public function __construct(
        public int $rating,
        public ?string $text,
        public ?string $authorName,
        public ?DateTimeImmutable $publishedAt,
        public ?string $language = null,
        public ?string $authorUrl = null,
        public ?string $authorPhotoUrl = null,
        public ?string $relativeTime = null,
        public ?string $sourceUrl = null,
    ) {}
}
