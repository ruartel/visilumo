<?php

namespace App\Modules\Integrations\Data;

use App\Enums\DataProvenance;

final readonly class AiResponse
{
    public function __construct(
        public string $text,
        public string $provider,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $costMicros,
        public DataProvenance $provenance = DataProvenance::Recommendation,
    ) {}
}
