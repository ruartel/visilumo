<?php

namespace App\Console\Commands;

use App\Models\BusinessDiscoveryCandidate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('discovery:prune-candidates')]
#[Description('Delete unselected business discovery candidates past their retention period')]
class PruneDiscoveryCandidates extends Command
{
    public function handle(): int
    {
        $days = (int) config('visilumo.discovery.candidate_retention_days', 7);

        $deleted = BusinessDiscoveryCandidate::withoutGlobalScopes()
            ->where('is_selected', false)
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} candidate(s).");

        return self::SUCCESS;
    }
}
