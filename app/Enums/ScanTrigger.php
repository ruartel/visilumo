<?php

namespace App\Enums;

enum ScanTrigger: string
{
    case Manual = 'manual';
    case Onboarding = 'onboarding';
    case Scheduled = 'scheduled';
    case Admin = 'admin';
}
