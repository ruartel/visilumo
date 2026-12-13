<?php

namespace App\Enums;

enum CompetitorStatus: string
{
    case Active = 'active';
    /** Discovered by a scan; shown to the user, never tracked until accepted. */
    case Suggested = 'suggested';
    case Dismissed = 'dismissed';
}
