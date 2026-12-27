<?php

namespace App\Modules\Scans;

use App\Enums\ScanStatus;
use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Enums\ScanTrigger;
use App\Enums\ScanType;
use App\Models\ApiUsageLog;
use App\Models\Business;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\ScanStep;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Scans\Events\ScanFinished;
use App\Modules\Scans\Exceptions\ScanAlreadyRunning;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Scan lifecycle: start (dedup, one active scan per business, quota, budget admission, dispatch), finish,
 * cancel, retry and stale recovery. Authorization happens before calling this service.
 */
class ScanService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly ScanBudget $budget,
        private readonly ScanStepRegistry $registry,
        private readonly ScanScopeResolver $scopes,
        private readonly ScanOrchestrator $orchestrator,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Starts a scan, or returns today's identical finished scan (deduplication: no quota, no calls).
     *
     * @throws ScanAlreadyRunning
     * @throws FeatureLimitExceeded
     * @throws ScanBudgetUnavailable
     */
    public function start(Business $business, ?User $actor, ScanType $type = ScanType::Manual, ScanTrigger $trigger = ScanTrigger::Manual): Scan
    {
        $steps = ScanStepKey::forType($type);
        if ($steps === []) {
            throw new InvalidArgumentException("Scan type [{$type->value}] has no steps configured.");
        }

        $organization = $business->organization;
        $scope = $this->scopes->resolve($business, $type);
        $dedupKey = $this->dedupKey($business, $type);

        $scan = DB::transaction(function () use ($business, $actor, $type, $trigger, $steps, $organization, $dedupKey, $scope) {
            $active = Scan::query()->where('active_lock', $this->activeLock($business))->first();
            if ($active) {
                throw new ScanAlreadyRunning($active);
            }

            $duplicate = Scan::query()
                ->where('business_id', $business->getKey())
                ->where('dedup_key', $dedupKey)
                ->whereIn('status', [ScanStatus::Completed->value, ScanStatus::PartiallyCompleted->value])
                ->where('created_at', '>=', now()->startOfDay())
                ->latest('id')
                ->first();
            if ($duplicate && $trigger !== ScanTrigger::Admin) {
                return $duplicate;
            }

            $estimate = $this->budget->estimate($this->plannedCalls($business, $steps, $scope));
            $this->budget->assertCanStart($estimate, $organization);

            $this->entitlements->consume($organization, $type->feature());

            $scan = new Scan([
                'business_id' => $business->getKey(),
                'previous_scan_id' => $this->latestFinishedScanId($business),
                'requested_by' => $actor?->getKey(),
                'type' => $type,
                'trigger' => $trigger,
                'status' => ScanStatus::Pending,
                'progress' => 0,
                'dedup_key' => $dedupKey,
                'active_lock' => $this->activeLock($business),
                'input' => $this->inputSnapshot($business),
                'scope' => $scope,
                'estimated_cost_micros' => $estimate,
                'quota_consumed' => true,
            ]);
            $scan->organization_id = $business->organization_id;

            try {
                $scan->save();
            } catch (UniqueConstraintViolationException) {
                throw new ScanAlreadyRunning;
            }

            $this->createSteps($scan, $steps);

            return $scan;
        });

        if ($scan->wasRecentlyCreated) {
            $this->audit->log('scan.started', $scan, ['type' => $type->value, 'trigger' => $trigger->value, 'estimated_micros' => $scan->estimated_cost_micros]);
            DB::afterCommit(fn () => $this->orchestrator->dispatch($scan));
        }

        return $scan;
    }

    /** Ends a scan, releases its lock, records actual cost, and refunds quota if nothing useful ran. */
    public function finish(Scan $scan, ?ScanStatus $status = null, ?string $error = null): Scan
    {
        $scan->refresh();
        if (! $scan->status->isActive() && $status === null) {
            return $scan; // Already finished (idempotent).
        }

        // Unfinished steps of a stopped scan are marked skipped so the UI is unambiguous.
        ScanStep::withoutGlobalScopes()
            ->where('scan_id', $scan->getKey())
            ->whereIn('status', [ScanStepStatus::Pending->value, ScanStepStatus::Running->value])
            ->where('step', '!=', ScanStepKey::Finalize->value)
            ->update(['status' => ScanStepStatus::Skipped->value, 'reason' => 'scan_stopped', 'updated_at' => now()]);

        $steps = ScanStep::withoutGlobalScopes()->where('scan_id', $scan->getKey())->get();
        $status ??= $this->statusFromSteps($steps);

        $refund = $status === ScanStatus::Failed || $status === ScanStatus::Cancelled;
        $hadQuota = $scan->quota_consumed;

        $scan->forceFill([
            'status' => $status,
            'active_lock' => null,
            'current_step' => null,
            'progress' => $status->hasResults() ? 100 : $scan->progress,
            'cost_micros' => (int) ApiUsageLog::query()->where('scan_id', $scan->getKey())->sum('cost_micros'),
            'error' => $error ?? $scan->error,
            'finished_at' => now(),
            'quota_consumed' => $refund ? false : $scan->quota_consumed,
        ])->save();

        ScanStep::withoutGlobalScopes()
            ->where('scan_id', $scan->getKey())
            ->where('step', ScanStepKey::Finalize->value)
            ->whereIn('status', [ScanStepStatus::Pending->value, ScanStepStatus::Running->value])
            ->update(['status' => ScanStepStatus::Completed->value, 'finished_at' => now(), 'updated_at' => now()]);

        if ($refund && $hadQuota) {
            $this->entitlements->release(Organization::query()->findOrFail($scan->organization_id), $scan->type->feature());
        }

        if ($status->hasResults()) {
            Business::withoutGlobalScopes()->whereKey($scan->business_id)->update(['last_scanned_at' => now()]);
        }

        $this->audit->log('scan.finished', $scan, ['status' => $status->value, 'cost_micros' => $scan->cost_micros], organizationId: $scan->organization_id);

        if ($status->hasResults()) {
            ScanFinished::dispatch($scan);
        }

        return $scan;
    }

    /** Stops an active scan; running jobs stop before their next step. Quota is refunded. */
    public function cancel(Scan $scan): Scan
    {
        if (! $scan->status->isActive()) {
            return $scan;
        }

        return $this->finish($scan, ScanStatus::Cancelled, 'cancelled');
    }

    /**
     * Re-runs the failed/skipped steps of a finished scan (and the steps that derive results) without
     * consuming quota again.
     *
     * @throws ScanAlreadyRunning
     */
    public function retry(Scan $scan): Scan
    {
        if (! $scan->status->isRetryable()) {
            return $scan;
        }

        DB::transaction(function () use ($scan) {
            $business = Business::withoutGlobalScopes()->findOrFail($scan->business_id);
            try {
                $scan->forceFill([
                    'status' => ScanStatus::Pending,
                    'active_lock' => $this->activeLock($business),
                    'error' => null,
                    'finished_at' => null,
                    'attempts' => $scan->attempts + 1,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                throw new ScanAlreadyRunning;
            }

            ScanStep::withoutGlobalScopes()
                ->where('scan_id', $scan->getKey())
                ->where(fn ($q) => $q->whereIn('status', [ScanStepStatus::Failed->value, ScanStepStatus::Skipped->value])
                    ->orWhereIn('step', [ScanStepKey::NormalizeResults->value, ScanStepKey::CalculateScore->value, ScanStepKey::Finalize->value]))
                ->update(['status' => ScanStepStatus::Pending->value, 'reason' => null, 'error' => null, 'updated_at' => now()]);
        });

        $this->audit->log('scan.retried', $scan, organizationId: $scan->organization_id);
        DB::afterCommit(fn () => $this->orchestrator->dispatch($scan->refresh()));

        return $scan;
    }

    /**
     * Scans whose jobs died without reporting (worker crash, lost job): resumed once from their
     * unfinished steps, then failed. Returns [resumed, failed].
     *
     * @return array{0: int, 1: int}
     */
    public function recoverStale(): array
    {
        $cutoff = now()->subMinutes((int) config('visilumo.scans.stale_after_minutes', 60));
        $stale = Scan::withoutGlobalScopes()
            ->whereIn('status', ScanStatus::activeValues())
            ->where('updated_at', '<', $cutoff)
            ->get();

        [$resumed, $failed] = [0, 0];
        foreach ($stale as $scan) {
            $recoveries = (int) data_get($scan->result, 'recoveries', 0);
            if ($recoveries < (int) config('visilumo.scans.max_recoveries', 1)) {
                ScanStep::withoutGlobalScopes()->where('scan_id', $scan->getKey())
                    ->where('status', ScanStepStatus::Running->value)
                    ->update(['status' => ScanStepStatus::Pending->value, 'reason' => 'recovered', 'updated_at' => now()]);
                $scan->forceFill(['result' => array_merge($scan->result ?? [], ['recoveries' => $recoveries + 1])])->save();
                $this->orchestrator->dispatch($scan);
                $resumed++;
            } else {
                $this->finish($scan, ScanStatus::Failed, 'stale');
                $failed++;
            }
        }

        return [$resumed, $failed];
    }

    public function activeScanFor(Business $business): ?Scan
    {
        return Scan::query()->where('active_lock', $this->activeLock($business))->first();
    }

    /**
     * @param  list<ScanStepKey>  $steps
     * @param  array<string, mixed>  $scope
     * @return list<array{0: string, 1: string, 2: int}>
     */
    public function plannedCalls(Business $business, array $steps, array $scope): array
    {
        $calls = [];
        foreach ($steps as $step) {
            array_push($calls, ...$this->registry->handler($step)->plannedCalls($business, $scope));
        }

        return $calls;
    }

    /** @param list<ScanStepKey> $steps */
    private function createSteps(Scan $scan, array $steps): void
    {
        foreach ($steps as $position => $key) {
            $step = new ScanStep([
                'step' => $key,
                'position' => $position + 1,
                'status' => ScanStepStatus::Pending,
                'is_optional' => $key !== ScanStepKey::Finalize,
            ]);
            $step->scan()->associate($scan);
            $step->organization_id = $scan->organization_id;
            $step->save();
        }
    }

    /**
     * Completed when no step failed; partially completed when some data-collecting step succeeded and
     * another failed; failed when every attempted data-collecting step failed.
     *
     * @param  Collection<int, ScanStep>  $steps
     */
    public function statusFromSteps($steps): ScanStatus
    {
        $collecting = $steps->filter(fn (ScanStep $s) => $s->step->collectsData());
        $failed = $steps->where('status', ScanStepStatus::Failed)->count();
        $completedCollecting = $collecting->where('status', ScanStepStatus::Completed)->count();
        $failedCollecting = $collecting->where('status', ScanStepStatus::Failed)->count();

        return match (true) {
            $failed === 0 => ScanStatus::Completed,
            $completedCollecting > 0 => ScanStatus::PartiallyCompleted,
            $failedCollecting > 0 => ScanStatus::Failed,
            default => ScanStatus::PartiallyCompleted,
        };
    }

    private function activeLock(Business $business): string
    {
        return 'business:'.$business->getKey();
    }

    /** Same business, type, inputs and day → same key. Changing any value the results depend on yields a new scan. */
    private function dedupKey(Business $business, ScanType $type): string
    {
        return hash('sha256', json_encode([$business->getKey(), $type->value, now()->toDateString(), $this->inputSnapshot($business), $this->profileSnapshot($business)]));
    }

    /** @return array<string, mixed> */
    private function inputSnapshot(Business $business): array
    {
        return [
            'website_url' => $business->website_url,
            'domain_aliases' => $business->domain_aliases,
            'listing' => $business->identity_provider_id,
            'keywords' => $business->keywords()->where('is_active', true)->orderBy('keyword')->get(['keyword', 'device', 'locale'])->toArray(),
            'competitors' => $business->competitors()->where('status', 'active')->orderBy('id')->pluck('id')->all(),
            'locale' => $business->locale,
        ];
    }

    /**
     * Profile details that findings and the score read. Part of the dedup key only (hashed), not stored in scans.input.
     *
     * @return array<string, mixed>
     */
    private function profileSnapshot(Business $business): array
    {
        $location = $business->primaryLocation()->first();

        return [
            'name' => $business->name,
            'phone' => $business->phone,
            'category' => $business->category,
            'description' => $business->description,
            'services' => $business->services,
            'address' => [$location?->address_line, $location?->city],
        ];
    }

    private function latestFinishedScanId(Business $business): ?int
    {
        return Scan::query()
            ->where('business_id', $business->getKey())
            ->whereIn('status', [ScanStatus::Completed->value, ScanStatus::PartiallyCompleted->value])
            ->latest('id')
            ->value('id');
    }
}
