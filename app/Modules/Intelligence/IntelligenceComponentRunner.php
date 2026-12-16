<?php

namespace App\Modules\Intelligence;

use App\Models\IntelligenceReport;
use App\Models\Organization;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Intelligence\Components\IntelligenceComponent;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one component of a report inside the report's tenant. A failure is recorded on the component (short
 * error code) and never stops the chain: the report ends as completed, partial or failed.
 * The component state is updated with a row lock; no transaction is held while a provider is called.
 */
class IntelligenceComponentRunner
{
    public function __construct(private readonly TenantContext $tenant, private readonly IntelligenceService $service) {}

    /** @param class-string<IntelligenceComponent>|null $componentClass */
    public function run(int $reportId, string $component, ?string $componentClass): void
    {
        $report = IntelligenceReport::withoutGlobalScopes()->find($reportId);
        if (! $report || in_array($report->status, ['cancelled', 'completed', 'failed'], true)) {
            return;
        }
        $state = ((array) $report->components)[$component] ?? null;
        if ($state === null || in_array($state['status'] ?? null, ['completed', 'skipped'], true)) {
            return; // not part of this report, or already done (idempotent retry)
        }

        $lock = Cache::lock("intel:{$reportId}:{$component}", 900);
        if (! $lock->get()) {
            return; // another worker is on it
        }

        try {
            $organization = Organization::query()->findOrFail($report->organization_id);
            $this->tenant->runAs($organization, function () use ($report, $component, $componentClass) {
                $this->mark($report, $component, ['status' => 'running', 'started_at' => now()->toIso8601String()], true);

                if ($componentClass === null) {
                    $this->service->contextFor($report->refresh());
                    $this->mark($report, $component, ['status' => 'completed']);

                    return;
                }

                try {
                    $context = $this->service->contextFor($report->refresh());
                    $meta = app($componentClass)->run($report, $context);
                    $this->mark($report, $component, ['status' => 'completed', 'finished_at' => now()->toIso8601String()] + $meta);
                } catch (AiException $e) {
                    $status = in_array($e->errorCode, ['feature_disabled', 'route_disabled', 'insufficient_data'], true) ? 'skipped' : 'failed';
                    $this->mark($report, $component, ['status' => $status, 'error' => $e->errorCode]);
                } catch (Throwable $e) {
                    Log::warning('Intelligence component failed', ['report' => $report->getKey(), 'component' => $component, 'exception' => $e::class]);
                    report($e);
                    $this->mark($report, $component, ['status' => 'failed', 'error' => 'internal_error']);
                }
            });
        } finally {
            $lock->release();
        }
    }

    /** @param array<string, mixed> $state */
    private function mark(IntelligenceReport $report, string $component, array $state, bool $starting = false): void
    {
        DB::transaction(function () use ($report, $component, $state, $starting) {
            $row = IntelligenceReport::withoutGlobalScopes()->lockForUpdate()->findOrFail($report->getKey());
            $components = (array) $row->components;
            $components[$component] = $starting ? $state : array_merge($components[$component] ?? [], $state);
            $attributes = ['components' => $components];
            if ($row->status === 'pending') {
                $attributes['status'] = 'running';
                $attributes['started_at'] = now();
            }
            $row->forceFill($attributes)->save();
        });
        $report->refresh();
    }
}
