<?php

namespace App\Modules\Scans;

use App\Enums\ScanStatus;
use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Enums\ScanTrigger;
use App\Enums\ScanType;
use App\Models\Business;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\ScanStep;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Scans\Exceptions\ScanAlreadyRunning;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Modules\Scans\Jobs\RunScanJob;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Scan lifecycle: start (dedup, active lock, quota, budget reservation, dispatch), finish,
 * cancel, retry and stale recovery. Authorization happens before calling this service.
 */
class ScanService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly ScanBudget $budget,
        private readonly ScanStepRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Starts a scan, or returns today's identical finished scan (deduplication: no quota, no calls).
     *
     * @throws ScanAlreadyRunning
     * @throws FeatureLimitExceeded
     * @throws ScanBudgetUnavailable
     */
    public function start(Business $business, ?User $actor, ScanType $type = ScanType::FullAudit, ScanTrigger $trigger = ScanTrigger::Manual): Scan
    {
        $steps = ScanStepKey::forType($type);
        if ($steps === []) {
            throw new InvalidArgumentException("Scan type [{$type->value}] is not available yet.");
        }

        $organization = $business->organization;
        $dedupKey = $this->dedupKey($business, $type);

        $scan = DB::transaction(function () use ($business, $actor, $type, $trigger, $steps, $organization, $dedupKey) {
            $active = Scan::query()->where('active_lock', $this->activeLock($business, $type))->first();
            if ($active) {
                throw new ScanAlreadyRunning($active);
            }

            $duplicate = Scan::query()
                ->where('business_id', $business->getKey())
                ->where('dedup_key', $dedupKey)
                ->where('status', ScanStatus::Completed->value)
                ->where('created_at', '>=', now()->startOfDay())
                ->latest('id')
                ->first();
            if ($duplicate && $trigger !== ScanTrigger::Admin) {
                return $duplicate;
            }

            $estimate = $this->budget->estimate($this->plannedCalls($business, $steps));
            $this->budget->assertCanReserve($estimate);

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
                'active_lock' => $this->activeLock($business, $type),
                'input' => $this->inputSnapshot($business),
                'reserved_cost_micros' => $estimate,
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
            $this->audit->log('scan.started', $scan, ['type' => $type->value, 'trigger' => $trigger->value, 'reserved_micros' => $scan->reserved_cost_micros]);
            RunScanJob::dispatch($scan->getKey())->afterCommit();
        }

        return $scan;
    }

    /** Ends a scan, releases its lock and reservation, records cost, and refunds quota if nothing ran. */
    public function finish(Scan $scan, ?ScanStatus $status = null, ?string $error = null): Scan
    {
        $steps = ScanStep::withoutGlobalScopes()->where('scan_id', $scan->getKey())->get();
        $status ??= $this->statusFromSteps($steps);

        $refund = $status === ScanStatus::Failed || $status === ScanStatus::Cancelled;
        $hadQuota = $scan->quota_consumed;

        $scan->forceFill([
            'status' => $status,
            'active_lock' => null,
            'progress' => $status->hasResults() ? 100 : $scan->progress,
            'reserved_cost_micros' => 0,
            'cost_micros' => $this->budget->actualCost($scan),
            'error' => $error ?? $scan->error,
            'finished_at' => now(),
            'quota_consumed' => $refund ? false : $scan->quota_consumed,
        ])->save();

        if ($refund && $hadQuota) {
            $this->entitlements->release(Organization::query()->findOrFail($scan->organization_id), $scan->type->feature());
        }

        // Unfinished steps of a stopped scan are marked skipped so the UI is unambiguous.
        ScanStep::withoutGlobalScopes()
            ->where('scan_id', $scan->getKey())
            ->whereIn('status', [ScanStepStatus::Pending->value, ScanStepStatus::Running->value])
            ->update(['status' => ScanStepStatus::Skipped->value, 'reason' => 'scan_stopped', 'updated_at' => now()]);

        if ($status->hasResults()) {
            Business::withoutGlobalScopes()->whereKey($scan->business_id)->update(['last_scanned_at' => now()]);
        }

        $this->audit->log('scan.finished', $scan, ['status' => $status->value, 'cost_micros' => $scan->cost_micros], organizationId: $scan->organization_id);

        return $scan;
    }

    /** Admin action: stop an active scan between steps. Quota is refunded. */
    public function cancel(Scan $scan): Scan
    {
        if (! $scan->status->isActive()) {
            return $scan;
        }

        return $this->finish($scan, ScanStatus::Cancelled, 'cancelled');
    }

    /**
     * Admin action: re-run the failed/skipped steps of a finished scan without consuming quota again.
     *
     * @throws ScanAlreadyRunning
     */
    public function retry(Scan $scan): Scan
    {
        if (! in_array($scan->status, [ScanStatus::Failed, ScanStatus::Partial, ScanStatus::Cancelled], true)) {
            return $scan;
        }

        DB::transaction(function () use ($scan) {
            $business = Business::withoutGlobalScopes()->findOrFail($scan->business_id);
            try {
                $scan->forceFill([
                    'status' => ScanStatus::Pending,
                    'active_lock' => $this->activeLock($business, $scan->type),
                    'error' => null,
                    'finished_at' => null,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                throw new ScanAlreadyRunning;
            }

            ScanStep::withoutGlobalScopes()
                ->where('scan_id', $scan->getKey())
                ->where(fn ($q) => $q->whereIn('status', [ScanStepStatus::Failed->value, ScanStepStatus::Skipped->value])
                    ->orWhere('step', ScanStepKey::Scoring->value))
                ->update(['status' => ScanStepStatus::Pending->value, 'reason' => null, 'error' => null, 'updated_at' => now()]);
        });

        $this->audit->log('scan.retried', $scan, organizationId: $scan->organization_id);
        RunScanJob::dispatch($scan->getKey(), now()->getTimestamp())->afterCommit();

        return $scan;
    }

    /** Fails scans whose job died without reporting (worker crash). Returns how many were recovered. */
    public function recoverStale(): int
    {
        $cutoff = now()->subMinutes((int) config('visilumo.scans.stale_after_minutes', 60));
        $stale = Scan::withoutGlobalScopes()
            ->whereIn('status', [ScanStatus::Pending->value, ScanStatus::Running->value])
            ->where('updated_at', '<', $cutoff)
            ->get();

        foreach ($stale as $scan) {
            $this->finish($scan, ScanStatus::Failed, 'stale');
        }

        return $stale->count();
    }

    public function activeScanFor(Business $business, ScanType $type = ScanType::FullAudit): ?Scan
    {
        return Scan::query()->where('active_lock', $this->activeLock($business, $type))->first();
    }

    /** @param list<ScanStepKey> $steps @return list<array{0: string, 1: string, 2: int}> */
    private function plannedCalls(Business $business, array $steps): array
    {
        $calls = [];
        foreach ($steps as $step) {
            array_push($calls, ...$this->registry->handler($step)->plannedCalls($business));
        }

        return $calls;
    }

    /** @param list<ScanStepKey> $steps */
    private function createSteps(Scan $scan, array $steps): void
    {
        foreach ($steps as $position => $key) {
            $step = new ScanStep(['step' => $key, 'position' => $position + 1, 'status' => ScanStepStatus::Pending]);
            $step->scan()->associate($scan);
            $step->organization_id = $scan->organization_id;
            $step->save();
        }
    }

    /** @param Collection<int, ScanStep> $steps */
    private function statusFromSteps($steps): ScanStatus
    {
        $completed = $steps->where('status', ScanStepStatus::Completed)->count();
        $failed = $steps->where('status', ScanStepStatus::Failed)->count();

        return match (true) {
            $failed === 0 => ScanStatus::Completed,
            $completed > 0 => ScanStatus::Partial,
            default => ScanStatus::Failed,
        };
    }

    private function activeLock(Business $business, ScanType $type): string
    {
        return 'business:'.$business->getKey().':'.$type->value;
    }

    /** Same business, type, inputs and day → same key. Changing keywords or website yields a new scan. */
    private function dedupKey(Business $business, ScanType $type): string
    {
        return hash('sha256', json_encode([$business->getKey(), $type->value, now()->toDateString(), $this->inputSnapshot($business)]));
    }

    /** @return array<string, mixed> */
    private function inputSnapshot(Business $business): array
    {
        return [
            'website_url' => $business->website_url,
            'listing' => $business->identity_provider_id,
            'keywords' => $business->keywords()->where('is_active', true)->orderBy('keyword')->pluck('keyword')->all(),
            'locale' => $business->locale,
        ];
    }

    private function latestFinishedScanId(Business $business): ?int
    {
        return Scan::query()
            ->where('business_id', $business->getKey())
            ->whereIn('status', [ScanStatus::Completed->value, ScanStatus::Partial->value])
            ->latest('id')
            ->value('id');
    }
}
