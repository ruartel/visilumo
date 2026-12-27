<?php

namespace App\Modules\Integrations\Contracts;

use BackedEnum;

/** An allowlisted provider error code that is safe to store and explain. Everything else in an error body is dropped. */
interface ProviderErrorReason extends BackedEnum
{
    /** What the super admin should do (the admin panel is English only). */
    public function hint(): string;

    /** False when repeating the same request cannot succeed until someone changes the provider account or our settings. */
    public function isRetryable(): bool;
}
