<?php

namespace App\Modules\Billing\Data;

use DateTimeImmutable;

final readonly class CheckoutSession
{
    public function __construct(
        public string $providerSessionId,
        public string $redirectUrl,
        public ?DateTimeImmutable $expiresAt = null,
    ) {}
}
