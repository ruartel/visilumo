<?php

namespace App\Console\Commands;

use App\Modules\Integrations\Budget\ApiBudgetService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('api:reconcile')]
#[Description('Settle provider reservations left open by crashed workers (charged at their estimate: failed calls are not assumed free)')]
class ReconcileApiBudgets extends Command
{
    public function handle(ApiBudgetService $budgets): int
    {
        $this->info('Settled '.$budgets->reconcile().' stale reservation(s).');

        return self::SUCCESS;
    }
}
