<?php

namespace App\Enums;

enum BillingInterval: string
{
    case None = 'none';
    case OneTime = 'one_time';
    case Monthly = 'monthly';
    case Annual = 'annual';
}
