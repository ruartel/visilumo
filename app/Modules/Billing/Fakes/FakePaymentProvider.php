<?php

namespace App\Modules\Billing\Fakes;

use App\Modules\Billing\Contracts\PaymentProviderInterface;
use App\Modules\Billing\Data\CheckoutRequest;
use App\Modules\Billing\Data\CheckoutSession;
use App\Modules\Billing\Data\PaymentEvent;
use App\Modules\Billing\Data\RefundResult;
use App\Modules\Billing\Enums\PaymentEventType;
use App\Modules\Billing\Exceptions\InvalidWebhookSignature;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Offline payment gateway. No money moves. Webhooks are HMAC-SHA256 signed with
 * config('visibora.billing.fake_webhook_secret') so the verification path can be tested.
 */
class FakePaymentProvider implements PaymentProviderInterface
{
    public const SIGNATURE_HEADER = 'x-fake-signature';

    public function key(): string
    {
        return 'fake';
    }

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        // Idempotent: the same key always returns the same session.
        $sessionId = Cache::rememberForever(
            'fake_payment.checkout.'.$request->idempotencyKey,
            fn () => 'fake_cs_'.substr(hash('sha256', $request->idempotencyKey), 0, 24),
        );

        return new CheckoutSession(
            providerSessionId: $sessionId,
            redirectUrl: url('/billing/fake-checkout/'.$sessionId),
            expiresAt: new DateTimeImmutable('+30 minutes'),
        );
    }

    public function parseWebhook(string $rawBody, array $headers): PaymentEvent
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $signature = $headers[self::SIGNATURE_HEADER] ?? null;
        $signature = is_array($signature) ? ($signature[0] ?? null) : $signature;

        if (! is_string($signature) || ! hash_equals(self::sign($rawBody), $signature)) {
            throw new InvalidWebhookSignature('Invalid fake webhook signature.');
        }

        $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);

        return new PaymentEvent(
            eventId: (string) $payload['id'],
            type: PaymentEventType::from($payload['type']),
            providerPaymentId: (string) $payload['payment_id'],
            amountMinor: (int) $payload['amount_minor'],
            currency: (string) $payload['currency'],
            providerSubscriptionId: $payload['subscription_id'] ?? null,
            metadata: (array) ($payload['metadata'] ?? []),
        );
    }

    public function refund(string $providerPaymentId, int $amountMinor, string $idempotencyKey): RefundResult
    {
        $refundId = Cache::rememberForever(
            'fake_payment.refund.'.$idempotencyKey,
            fn () => 'fake_re_'.substr(hash('sha256', $idempotencyKey), 0, 24),
        );

        return new RefundResult($refundId, $amountMinor, true);
    }

    public function cancelSubscription(string $providerSubscriptionId): void
    {
        // Nothing to do offline.
    }

    public static function sign(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, (string) config('visibora.billing.fake_webhook_secret'));
    }
}
