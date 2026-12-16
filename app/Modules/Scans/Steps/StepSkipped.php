<?php

namespace App\Modules\Scans\Steps;

use RuntimeException;

/** A step could not run for a known, non-error reason. The reason is a translation key suffix. */
class StepSkipped extends RuntimeException
{
    /** @param array<string, mixed> $summary */
    public function __construct(public readonly string $reason, public readonly array $summary = [])
    {
        parent::__construct($reason);
    }
}
