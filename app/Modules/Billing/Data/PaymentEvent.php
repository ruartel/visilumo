<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Enums\PaymentEventType;

final readonly class PaymentEvent
{
    /** @param array<string, mixed> $metadata */
    public function __construct(
        public string $eventId,
        public PaymentEventType $type,
        public string $providerPaymentId,
        public int $amountMinor,
        public string $currency,
        public ?string $providerSubscriptionId = null,
        public array $metadata = [],
    ) {}
}
