<?php

namespace App\Modules\Scans\Steps;

use App\Enums\ScanStepKey;
use App\Models\Business;
use App\Models\Scan;
use App\Modules\Evidence\EvidenceNormalizer;
use App\Modules\Evidence\FindingsEngine;

class NormalizeResultsStep implements ScanStepHandler
{
    public function __construct(
        private readonly EvidenceNormalizer $normalizer,
        private readonly FindingsEngine $findings,
    ) {}

    public function key(): ScanStepKey
    {
        return ScanStepKey::NormalizeResults;
    }

    public function plannedCalls(Business $business, array $scope): array
    {
        return [];
    }

    public function handle(Scan $scan, Business $business): array
    {
        return [
            'metrics' => $this->normalizer->normalize($scan, $business),
            'findings' => $this->findings->generate($scan, $business),
        ];
    }
}
