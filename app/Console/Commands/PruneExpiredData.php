<?php

namespace App\Console\Commands;

use App\Modules\Retention\RetentionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('visilumo:prune')]
#[Description('Apply data retention: clear expired provider content and delete old raw evidence, cached responses and usage logs')]
class PruneExpiredData extends Command
{
    public function handle(RetentionService $retention): int
    {
        foreach ($retention->prune() as $kind => $count) {
            $this->line("{$kind}: {$count}");
        }

        return self::SUCCESS;
    }
}
