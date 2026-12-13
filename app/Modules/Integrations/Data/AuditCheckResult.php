<?php

namespace App\Modules\Integrations\Data;

use App\Enums\AuditCheckStatus;
use App\Enums\FindingSeverity;

final readonly class AuditCheckResult
{
    /** @param array<string, mixed> $details Facts behind the status (counts, sample URLs). Untrusted strings. */
    public function __construct(
        public string $key,
        public string $category,
        public AuditCheckStatus $status,
        public FindingSeverity $severity,
        public array $details = [],
    ) {}
}
