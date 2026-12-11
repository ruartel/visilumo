<?php

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Data\CheckoutRequest;
use App\Modules\Billing\Data\CheckoutSession;
use App\Modules\Billing\Data\PaymentEvent;
use App\Modules\Billing\Data\RefundResult;
use App\Modules\Billing\Exceptions\InvalidWebhookSignature;

/**
 * Payment gateway using HOSTED payment pages only. Visilumo never receives or stores
 * card numbers or CVV.
 *
 * Implementations MUST:
 * - pass the idempotency key to the gateway where supported (prevents duplicate charges);
 * - verify webhook authenticity server-side (signature and/or re-fetching the transaction
 *   from the gateway API) before returning a PaymentEvent;
 * - never trust amounts or statuses coming from the browser redirect.
 */
interface PaymentProviderInterface
{
    public function key(): string;

    public function createCheckout(CheckoutRequest $request): CheckoutSession;

    /**
     * @param  array<string, string|list<string>>  $headers
     *
     * @throws InvalidWebhookSignature
     */
    public function parseWebhook(string $rawBody, array $headers): PaymentEvent;

    public function refund(string $providerPaymentId, int $amountMinor, string $idempotencyKey): RefundResult;

    public function cancelSubscription(string $providerSubscriptionId): void;
}
