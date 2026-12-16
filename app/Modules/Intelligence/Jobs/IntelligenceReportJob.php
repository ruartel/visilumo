<?php

namespace App\Modules\Intelligence\Jobs;

use App\Modules\Intelligence\Components\IntelligenceComponent;
use App\Modules\Intelligence\IntelligenceComponentRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One component of an intelligence report as a queued job. Carries only the report id; the tenant is
 * re-derived from the report row. Component errors are caught by the runner so the chain always continues.
 */
abstract class IntelligenceReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(public readonly int $reportId) {}

    abstract public function component(): string;

    /** @return class-string<IntelligenceComponent>|null */
    abstract public function componentClass(): ?string;

    public function handle(IntelligenceComponentRunner $runner): void
    {
        $runner->run($this->reportId, $this->component(), $this->componentClass());
    }
}
