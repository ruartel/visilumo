<?php

namespace App\Modules\Intelligence;

use App\Enums\AiTaskType;
use App\Enums\Feature;
use App\Http\Controllers\Businesses\BusinessInsightsController;
use App\Models\Business;
use App\Models\IntelligenceReport;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\User;
use App\Modules\Ai\AiModelRouter;
use App\Modules\Ai\AiSettings;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Ai\Prompts\PromptRepository;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Intelligence\Data\BusinessContext;
use App\Modules\Intelligence\Jobs\AnalyzeReputationJob;
use App\Modules\Intelligence\Jobs\BuildBusinessContextJob;
use App\Modules\Intelligence\Jobs\DiscoverBusinessOpportunitiesJob;
use App\Modules\Intelligence\Jobs\FinalizeIntelligenceReportJob;
use App\Modules\Intelligence\Jobs\GenerateActionPlanJob;
use App\Modules\Intelligence\Jobs\GenerateBusinessIntelligenceJob;
use App\Modules\Intelligence\Jobs\GenerateCompetitorAnalysisJob;
use App\Modules\Intelligence\Jobs\GenerateRecommendationsJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Orchestrates an AI business-intelligence report for one business and one scan.
 *
 * - Requires a completed or partial scan (deterministic evidence first, AI second).
 * - Never regenerates on page views: a report is only created by an explicit request (or the optional
 *   post-scan hook) and an identical request (same scan, context hash, depth, locale, prompt versions and
 *   routing) reuses the existing report without consuming quota.
 * - Consumes one MonthlyAiAnalyses unit atomically; the unit is released when every component fails.
 * - Components run as a queued chain; each component fails independently (partial completion).
 */
class IntelligenceService
{
    public const COMPONENT_JOBS = [
        'intelligence' => GenerateBusinessIntelligenceJob::class,
        'competitors' => GenerateCompetitorAnalysisJob::class,
        'reputation' => AnalyzeReputationJob::class,
        'opportunities' => DiscoverBusinessOpportunitiesJob::class,
        'recommendations' => GenerateRecommendationsJob::class,
        'action_plan' => GenerateActionPlanJob::class,
    ];

    public const VERSION = 1;

    public function __construct(
        private readonly BusinessContextBuilder $contexts,
        private readonly EntitlementService $entitlements,
        private readonly AiSettings $settings,
        private readonly PromptRepository $prompts,
        private readonly AiModelRouter $router,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Requests a report (or returns the identical existing one). Throws AiException with a user-safe code.
     *
     * @throws AiException
     * @throws FeatureLimitExceeded
     */
    public function request(Business $business, ?User $user, ?string $locale = null, bool $force = false): IntelligenceReport
    {
        if ($this->settings->killSwitchEnabled()) {
            throw new AiException('kill_switch');
        }
        if (! $this->settings->featureEnabled('intelligence')) {
            throw new AiException('feature_disabled');
        }

        $scan = BusinessInsightsController::latestScan($business);
        if (! $scan) {
            throw new AiException('no_scan');
        }

        $organization = Organization::query()->findOrFail($business->organization_id);
        $locale = in_array($locale, ['he', 'en'], true) ? $locale : ($business->locale ?: 'he');
        $depth = $this->entitlements->enabled($organization, Feature::FullAiAnalysis) ? 'full' : 'basic';
        $components = $this->components($organization, $depth);

        $context = $this->contexts->build($business, $scan, $locale);
        $fingerprint = $this->fingerprint($scan, $context, $depth, $locale, $components);

        return Cache::lock('intel-request:'.$business->getKey(), 10)->block(5, function () use ($business, $organization, $user, $scan, $context, $fingerprint, $depth, $locale, $components, $force) {
            if (! $force) {
                $existing = IntelligenceReport::withoutGlobalScopes()
                    ->where('organization_id', $business->organization_id)
                    ->where('business_id', $business->getKey())
                    ->where('fingerprint', $fingerprint)
                    ->whereIn('status', ['pending', 'running', 'completed', 'partial'])
                    ->where('created_at', '>=', now()->subDays($this->settings->reuseDays()))
                    ->latest('id')->first();
                if ($existing) {
                    return $existing;
                }
            }

            $this->entitlements->consume($organization, Feature::MonthlyAiAnalyses);

            try {
                $report = DB::transaction(function () use ($business, $user, $scan, $context, $fingerprint, $depth, $locale, $components) {
                    $version = (int) IntelligenceReport::withoutGlobalScopes()->where('organization_id', $business->organization_id)
                        ->where('business_id', $business->getKey())->max('version') + 1;

                    $report = new IntelligenceReport;
                    $report->forceFill([
                        'organization_id' => $business->organization_id,
                        'business_id' => $business->getKey(),
                        'scan_id' => $scan->getKey(),
                        'requested_by' => $user?->getKey(),
                        'status' => 'pending',
                        'depth' => $depth,
                        'locale' => $locale,
                        'version' => $version,
                        'context_hash' => $context->hash,
                        'fingerprint' => $fingerprint,
                        'components' => array_fill_keys($components, ['status' => 'pending']),
                        'data_coverage' => $context->coverage,
                        'quota_consumed' => true,
                    ])->save();

                    return $report;
                });
            } catch (\Throwable $e) {
                $this->entitlements->release($organization, Feature::MonthlyAiAnalyses);
                throw $e;
            }

            $this->audit->log('intelligence.requested', $report, ['depth' => $depth, 'components' => $components], organizationId: $report->organization_id, userId: $user?->getKey());
            $this->dispatch($report);

            return $report;
        });
    }

    /** Re-runs failed components of a report (super admin "retry"); no additional quota. */
    public function retryFailed(IntelligenceReport $report): IntelligenceReport
    {
        $components = (array) $report->components;
        foreach ($components as $name => $state) {
            if (($state['status'] ?? null) === 'failed') {
                $components[$name] = ['status' => 'pending'];
            }
        }
        $report->forceFill(['components' => $components, 'status' => 'pending', 'error' => null])->save();
        $this->dispatch($report);

        return $report;
    }

    public function dispatch(IntelligenceReport $report): void
    {
        $jobs = [new BuildBusinessContextJob($report->getKey())];
        foreach (array_keys((array) $report->components) as $component) {
            $class = self::COMPONENT_JOBS[$component] ?? null;
            if ($class) {
                $jobs[] = new $class($report->getKey());
            }
        }
        $jobs[] = new FinalizeIntelligenceReportJob($report->getKey());

        DB::afterCommit(fn () => Bus::chain($jobs)->onQueue((string) config('visilumo.ai.queue', 'default'))->dispatch());
    }

    /**
     * Final status: completed when every component completed or was skipped; partial when at least one
     * component completed; failed (quota released) when nothing completed. Pending components left by a
     * crashed chain are marked failed so the report never stays "running" forever.
     */
    public function finalize(int $reportId): void
    {
        $organization = null;
        $release = false;

        DB::transaction(function () use ($reportId, &$organization, &$release) {
            $report = IntelligenceReport::withoutGlobalScopes()->lockForUpdate()->find($reportId);
            if (! $report || in_array($report->status, ['completed', 'partial', 'failed', 'cancelled'], true)) {
                return;
            }
            $components = (array) $report->components;
            $completed = 0;
            $failed = 0;
            $cost = 0;
            foreach ($components as $name => $state) {
                $status = $state['status'] ?? 'pending';
                if (in_array($status, ['pending', 'running'], true)) {
                    $components[$name] = array_merge($state, ['status' => 'failed', 'error' => 'not_finished']);
                    $status = 'failed';
                }
                $completed += $status === 'completed' ? 1 : 0;
                $failed += $status === 'failed' ? 1 : 0;
                $cost += (int) ($state['cost_micros'] ?? 0);
            }
            $status = match (true) {
                $completed === 0 => 'failed',
                $failed > 0 => 'partial',
                default => 'completed',
            };
            $release = $status === 'failed' && $report->quota_consumed;
            $report->forceFill([
                'components' => $components,
                'status' => $status,
                'cost_micros' => $cost,
                'generated_at' => $status === 'failed' ? null : now(),
                'error' => $status === 'failed' ? 'all_components_failed' : null,
                'quota_consumed' => $release ? false : $report->quota_consumed,
            ])->save();
            $organization = Organization::query()->find($report->organization_id);
        });

        if ($release && $organization) {
            $this->entitlements->release($organization, Feature::MonthlyAiAnalyses);
        }
    }

    public function cancel(IntelligenceReport $report, ?User $user): void
    {
        if (in_array($report->status, ['pending', 'running'], true)) {
            $report->forceFill(['status' => 'cancelled'])->save();
            $this->audit->log('intelligence.cancelled', $report, [], organizationId: $report->organization_id, userId: $user?->getKey());
        }
    }

    /** @return list<string> */
    public function components(Organization $organization, string $depth): array
    {
        if ($depth === 'basic') {
            return ['intelligence', 'recommendations'];
        }
        $out = ['intelligence'];
        if ($this->entitlements->enabled($organization, Feature::AiCompetitorIntelligence)) {
            $out[] = 'competitors';
        }
        if ($this->entitlements->enabled($organization, Feature::ReputationAnalysis)) {
            $out[] = 'reputation';
        }
        $out[] = 'opportunities';
        $out[] = 'recommendations';
        if ((int) $this->entitlements->limit($organization, Feature::ActionPlanHorizonDays) > 0) {
            $out[] = 'action_plan';
        }

        return $out;
    }

    /**
     * Context for a report: stored on the report by BuildBusinessContextJob so every component of one
     * report sees the same evidence even if new data arrives meanwhile.
     */
    public function contextFor(IntelligenceReport $report): BusinessContext
    {
        if (is_array($report->context) && $report->context !== []) {
            return BusinessContext::fromArray($report->context);
        }
        $business = Business::withoutGlobalScopes()->where('organization_id', $report->organization_id)->findOrFail($report->business_id);
        $scan = $report->scan_id ? Scan::withoutGlobalScopes()->where('organization_id', $report->organization_id)->find($report->scan_id) : null;
        $context = $this->contexts->build($business, $scan, $report->locale);
        $report->forceFill(['context' => $context->toArray(), 'context_hash' => $context->hash])->save();

        return $context;
    }

    /** @param list<string> $components */
    private function fingerprint(Scan $scan, BusinessContext $context, string $depth, string $locale, array $components): string
    {
        $tasks = [AiTaskType::BusinessSummary, AiTaskType::BusinessIntelligence, AiTaskType::CompetitorAnalysis, AiTaskType::ReputationAnalysis, AiTaskType::OpportunityDiscovery, AiTaskType::Recommendations];
        $versions = [];
        foreach ($tasks as $task) {
            try {
                $versionId = $this->prompts->published($task->value)->getKey();
            } catch (AiException) {
                $versionId = 0;
            }
            $route = $this->router->resolve($task);
            $versions[] = $task->value.':'.$versionId.':'.$route->provider.':'.$route->model;
        }

        // Recommendations are an output of reports themselves; leaving them out keeps a repeated request
        // (double click, second tab) on the same report instead of producing a new one.
        $inputHash = $this->contexts->hash(array_diff_key($context->data, ['existing_recommendations' => true]));

        return hash('sha256', implode('|', [self::VERSION, $scan->getKey(), $inputHash, $depth, $locale, implode(',', $components), implode(',', $versions)]));
    }
}
