<?php

namespace App\Modules\Discovery\Data;

/** What the user typed or pasted to find their own listing: a place ID, or search text with an optional point. */
final readonly class ListingQuery
{
    public function __construct(
        public ?string $placeId = null,
        public ?string $text = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->placeId === null && $this->text === null;
    }
}
