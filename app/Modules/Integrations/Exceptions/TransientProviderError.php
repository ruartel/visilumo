<?php

namespace App\Modules\Integrations\Exceptions;

use RuntimeException;

/**
 * Thrown by real drivers for retryable failures (HTTP 429/5xx, timeouts). The scan runner
 * lets the queue retry the job with backoff instead of marking the step as failed.
 */
class TransientProviderError extends RuntimeException {}
