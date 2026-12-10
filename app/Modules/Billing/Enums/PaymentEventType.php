<?php

namespace App\Modules\Billing\Enums;

enum PaymentEventType: string
{
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentFailed = 'payment.failed';
    case SubscriptionRenewed = 'subscription.renewed';
    case SubscriptionCanceled = 'subscription.canceled';
    case Refunded = 'payment.refunded';
}
