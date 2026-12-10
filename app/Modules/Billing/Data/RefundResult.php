<?php

namespace App\Modules\Billing\Data;

final readonly class RefundResult
{
    public function __construct(
        public string $providerRefundId,
        public int $amountMinor,
        public bool $succeeded,
    ) {}
}
