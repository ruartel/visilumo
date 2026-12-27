<?php

namespace App\Modules\Discovery\Exceptions;

use RuntimeException;

/** Discovery cannot run now (rate limit, kill switch, budget). The user can continue manually. */
class DiscoveryUnavailable extends RuntimeException
{
    public static function rateLimited(): self
    {
        return new self(__('onboarding.discovery.rate_limited'));
    }

    public static function linkNotRecognized(): self
    {
        return new self(__('onboarding.discovery.link_not_recognized'));
    }

    public static function blocked(): self
    {
        return new self(__('onboarding.discovery.unavailable'));
    }
}
