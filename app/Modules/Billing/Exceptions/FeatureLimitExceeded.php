<?php

namespace App\Modules\Billing\Exceptions;

use App\Enums\Feature;
use RuntimeException;

class FeatureLimitExceeded extends RuntimeException
{
    public function __construct(
        public readonly Feature $feature,
        public readonly ?int $limit,
    ) {
        parent::__construct(__('billing.limit_reached', [
            'feature' => $feature->label(),
            'limit' => $limit ?? '∞',
        ]));
    }
}
