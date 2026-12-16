<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\CompetitorCandidate;
use App\Modules\Integrations\Data\CompetitorDiscoveryRequest;

/** Finds businesses in the same category and area. Relevance scoring happens in the Competitors module. */
interface CompetitorDiscoveryProviderInterface
{
    public function key(): string;

    /** @return list<CompetitorCandidate> */
    public function discover(CompetitorDiscoveryRequest $request): array;
}
