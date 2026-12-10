<?php

namespace App\Enums;

enum PlanBillingType: string
{
    case Free = 'free';
    case OneTime = 'one_time';
    case Recurring = 'recurring';
    case Custom = 'custom';
}
