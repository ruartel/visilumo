<?php

namespace App\Modules\Geo;

use App\Enums\AiTaskType;
use App\Enums\Feature;
use App\Models\Business;
use App\Models\GeoQuery;
use App\Models\GeoResponse;
use App\Models\GeoRun;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Ai\AiCostEstimator;
use App\Modules\Ai\AiModelRouter;
use App\Modules\Ai\AiProviderRegistry;
use App\Modules\Ai\AiSettings;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Geo\Jobs\CalculateGeoScoreJob;
use App\Modules\Geo\Jobs\ExecuteGeoQueryJob;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * Starts and finishes GEO runs. One run = every active question x every allowed provider x N samples.
 *
 * Cost control: requests = questions x providers x samples is consumed from MonthlyAiVisibilityChecks
 * up front (atomic) and failed requests are given back. Providers are limited to the platform list
 * (super admin) and the plan's MaxGeoProviders; samples to min(platform, plan). Each request still goes
 * through AiManager (kill switch, budgets, per-call cost cap). Only one active run per business.
 * Runs are trended only against runs with the same comparability key (same method, questions, providers).
 */
class GeoRunService
{
    public function __construct(
        private readonly AiSettings $settings,
        private readonly EntitlementService $entitlements,
        private readonly AiProviderRegistry $registry,
        private readonly AiModelRouter $router,
        private readonly AiCostEstimator $costs,
        private readonly AuditLogger $audit,
        private readonly GeoScoreCalculator $calculator,
    ) {}

    /**
     * @param  list<string>|null  $providers  requested subset (defaults to every allowed provider)
     *
     * @throws AiException
     * @throws FeatureLimitExceeded
     */
    public function start(Business $business, ?User $user, ?array $providers = null, string $trigger = 'manual'): GeoRun
    {
        if ($this->settings->killSwitchEnabled()) {
            throw new AiException('kill_switch');
        }
        if (! $this->settings->featureEnabled('geo')) {
            throw new AiException('feature_disabled');
        }
        $organization = Organization::query()->findOrFail($business->organization_id);

        $queries = GeoQuery::withoutGlobalScopes()->where('organization_id', $business->organization_id)->where('business_id', $business->getKey())
            ->where('is_active', true)->orderBy('id')->get();
        $limit = $this->entitlements->limit($organization, Feature::MaxGeoQueriesPerBusiness);
        if ($limit !== null) {
            $queries = $queries->take($limit); // never more than the plan allows, even if activated before a downgrade
        }
        if ($queries->isEmpty()) {
            throw new AiException('no_queries');
        }

        $providers = $this->allowedProviders($organization, $providers);
        if ($providers === []) {
            throw new AiException('provider_unavailable');
        }
        $samples = $this->samples($organization);
        $planned = $queries->count() * count($providers) * $samples;

        $this->entitlements->consume($organization, Feature::MonthlyAiVisibilityChecks, $planned);

        try {
            $run = DB::transaction(function () use ($business, $user, $queries, $providers, $samples, $planned, $trigger) {
                $run = new GeoRun;
                $run->forceFill([
                    'organization_id' => $business->organization_id,
                    'business_id' => $business->getKey(),
                    'requested_by' => $user?->getKey(),
                    'status' => 'pending',
                    'trigger' => $trigger,
                    'providers' => array_map(fn ($p) => ['provider' => $p, 'model' => $this->settings->geoModel($p)], $providers),
                    'samples_per_query' => $samples,
                    'query_count' => $queries->count(),
                    'planned_requests' => $planned,
                    'comparability_key' => $this->comparabilityKey($queries, $providers, $samples),
                    'estimated_cost_micros' => $this->estimate($queries, $providers, $samples),
                    'quota_consumed' => $planned,
                    'active_lock' => 'geo:'.$business->getKey(),
                ])->save();

                foreach ($queries as $query) {
                    foreach ($providers as $provider) {
                        for ($s = 1; $s <= $samples; $s++) {
                            $response = new GeoResponse;
                            $response->forceFill([
                                'organization_id' => $business->organization_id,
                                'geo_run_id' => $run->getKey(),
                                'geo_query_id' => $query->getKey(),
                                'query_version' => $query->version,
                                'query_text' => $query->query_text,
                                'query_type' => $query->query_type->value,
                                'is_branded' => $query->is_branded,
                                'provider' => $provider,
                                'model' => $this->settings->geoModel($provider),
                                'locale' => $query->locale,
                                'location_context' => $query->location_context,
                                'sample_index' => $s,
                                'status' => 'pending',
                            ])->save();
                        }
                    }
                }

                return $run;
            });
        } catch (QueryException $e) {
            $this->entitlements->release($organization, Feature::MonthlyAiVisibilityChecks, $planned);
            if (str_contains($e->getMessage(), 'active_lock')) {
                throw new AiException('busy');
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->entitlements->release($organization, Feature::MonthlyAiVisibilityChecks, $planned);
            throw $e;
        }

        $this->audit->log('geo_run.started', $run, ['requests' => $planned, 'providers' => $providers], organizationId: $run->organization_id, userId: $user?->getKey());
        $this->dispatch($run);

        return $run;
    }

    public function dispatch(GeoRun $run): void
    {
        $ids = GeoResponse::withoutGlobalScopes()->where('organization_id', $run->organization_id)->where('geo_run_id', $run->getKey())
            ->where('status', 'pending')->orderBy('id')->pluck('id');
        $runId = $run->getKey();
        $jobs = $ids->map(fn ($id) => new ExecuteGeoQueryJob($id))->all();

        DB::afterCommit(function () use ($runId, $jobs) {
            $batch = Bus::batch($jobs)
                ->name('geo-run-'.$runId)
                ->allowFailures()
                ->onQueue((string) config('visilumo.ai.queue', 'default'))
                ->finally(fn () => CalculateGeoScoreJob::dispatch($runId))
                ->dispatch();
            GeoRun::withoutGlobalScopes()->whereKey($runId)->whereNull('batch_id')->update(['batch_id' => $batch->id]);
        });
    }

    /** Completes a run: score, status, cost, quota refund for failed requests, release the active lock. */
    public function finish(GeoRun $run): GeoRun
    {
        $refund = 0;
        DB::transaction(function () use ($run, &$refund) {
            $row = GeoRun::withoutGlobalScopes()->lockForUpdate()->findOrFail($run->getKey());
            if (in_array($row->status, ['completed', 'partial', 'failed'], true)) {
                return;
            }
            // Requests that never ran (e.g. cancelled run or crashed worker) count as failed.
            GeoResponse::withoutGlobalScopes()->where('organization_id', $row->organization_id)->where('geo_run_id', $row->getKey())
                ->where('status', 'pending')->update(['status' => 'failed', 'error' => 'not_executed', 'updated_at' => now()]);
            $responses = GeoResponse::withoutGlobalScopes()->where('organization_id', $row->organization_id)->where('geo_run_id', $row->getKey());
            $completed = (clone $responses)->where('status', 'completed')->count();
            $failed = (clone $responses)->where('status', '!=', 'completed')->count();
            $refund = min($failed, (int) $row->quota_consumed);

            $row->forceFill([
                'status' => $row->status === 'cancelled' ? 'cancelled' : ($completed === 0 ? 'failed' : ($failed > 0 ? 'partial' : 'completed')),
                'completed_requests' => $completed,
                'failed_requests' => $failed,
                'cost_micros' => (int) (clone $responses)->sum('cost_micros'),
                'quota_consumed' => (int) $row->quota_consumed - $refund,
                'active_lock' => null,
                'finished_at' => now(),
            ])->save();
        });

        $run->refresh();
        if ($refund > 0) {
            $this->entitlements->release(Organization::query()->findOrFail($run->organization_id), Feature::MonthlyAiVisibilityChecks, $refund);
        }
        if ($run->completed_requests > 0) {
            $this->calculator->calculate($run);
        }

        return $run;
    }

    public function cancel(GeoRun $run, ?User $user): void
    {
        if (in_array($run->status, ['pending', 'running'], true)) {
            $run->forceFill(['status' => 'cancelled'])->save();
            $this->audit->log('geo_run.cancelled', $run, [], organizationId: $run->organization_id, userId: $user?->getKey());
        }
    }

    /**
     * @param  list<string>|null  $requested
     * @return list<string>
     */
    public function allowedProviders(Organization $organization, ?array $requested = null): array
    {
        $platform = array_values(array_filter($this->settings->geoProviders(), fn ($p) => $this->registry->has($p) && $this->settings->geoModel($p) !== null));
        $providers = $requested === null ? $platform : array_values(array_intersect($platform, $requested));
        $max = $this->entitlements->limit($organization, Feature::MaxGeoProviders);

        return $max === null ? $providers : array_slice($providers, 0, max(0, $max));
    }

    public function samples(Organization $organization): int
    {
        $plan = $this->entitlements->limit($organization, Feature::GeoSamplesPerQuery);

        return max(1, min($this->settings->geoSamplesPerQuery(), $plan ?? PHP_INT_MAX));
    }

    /** Requests a run would make right now (shown before the owner starts a run). */
    public function plannedRequests(Business $business): int
    {
        $organization = Organization::query()->findOrFail($business->organization_id);
        $limit = $this->entitlements->limit($organization, Feature::MaxGeoQueriesPerBusiness);
        $active = GeoQuery::withoutGlobalScopes()->where('organization_id', $business->organization_id)->where('business_id', $business->getKey())->where('is_active', true)->count();
        $active = $limit === null ? $active : min($active, $limit);

        return $active * count($this->allowedProviders($organization)) * $this->samples($organization);
    }

    /**
     * @param  Collection<int, GeoQuery>  $queries
     * @param  list<string>  $providers
     */
    private function estimate($queries, array $providers, int $samples): int
    {
        $total = 0;
        $route = $this->router->resolve(AiTaskType::GeoVisibilityQuery);
        foreach ($queries as $query) {
            foreach ($providers as $provider) {
                $total += $samples * $this->costs->estimate($provider, (string) $this->settings->geoModel($provider),
                    AiCostEstimator::tokens($query->query_text) + 50, $route->maxOutputTokens, $this->settings->geoWebSearch());
            }
        }

        return $total;
    }

    /**
     * @param  Collection<int, GeoQuery>  $queries
     * @param  list<string>  $providers
     */
    private function comparabilityKey($queries, array $providers, int $samples): string
    {
        $p = array_map(fn ($x) => $x.':'.$this->settings->geoModel($x), $providers);
        sort($p);
        $q = $queries->map(fn (GeoQuery $q) => $q->getKey().'v'.$q->version)->sort()->values()->all();

        return hash('sha256', implode('|', [config('visilumo.ai.geo.method_version', 'geo-v1'), implode(',', $p), $samples, implode(',', $q), $this->settings->geoWebSearch() ? 'web' : 'noweb']));
    }
}
