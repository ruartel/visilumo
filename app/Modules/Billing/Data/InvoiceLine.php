<?php

namespace App\Modules\Billing\Data;

final readonly class InvoiceLine
{
    public function __construct(
        public string $description,
        public int $unitPriceMinor,
        public int $quantity = 1,
    ) {}
}
