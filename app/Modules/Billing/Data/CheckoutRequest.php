<?php

namespace App\Modules\Billing\Data;

use App\Enums\BillingInterval;

final readonly class CheckoutRequest
{
    public function __construct(
        public int $organizationId,
        public string $planCode,
        public BillingInterval $interval,
        public int $amountMinor,
        public string $currency,
        public string $idempotencyKey,
        public string $successUrl,
        public string $cancelUrl,
        public string $customerEmail,
        public ?string $couponCode = null,
    ) {}
}
