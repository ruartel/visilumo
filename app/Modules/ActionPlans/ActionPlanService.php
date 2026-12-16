<?php

namespace App\Modules\ActionPlans;

use App\Enums\Feature;
use App\Enums\Level;
use App\Enums\RecommendationPriority;
use App\Enums\RecommendationStatus;
use App\Enums\TaskPhase;
use App\Enums\TaskStatus;
use App\Models\ActionPlan;
use App\Models\Business;
use App\Models\IntelligenceReport;
use App\Models\Organization;
use App\Models\Recommendation;
use App\Models\Task;
use App\Models\User;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Turns active recommendations into a phased action plan (quick wins, first week, 30/60/90 days).
 * Deterministic: no AI call, so regenerating is free and reproducible. Regeneration is always explicit
 * (button or a new intelligence report) and never touches what the owner decided: completed, in-progress,
 * dismissed and deferred tasks keep their status, notes and any due date the owner set.
 */
class ActionPlanService
{
    private const PHASE_DAYS = ['quick_win' => 3, 'week_1' => 7, 'days_30' => 30, 'days_60' => 60, 'days_90' => 90];

    private const MAX_TASKS = 30;

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws AiException feature_disabled when the plan has no action plan */
    public function generate(Business $business, ?User $user, ?IntelligenceReport $report = null): ActionPlan
    {
        $organization = Organization::query()->findOrFail($business->organization_id);
        $horizon = (int) $this->entitlements->limit($organization, Feature::ActionPlanHorizonDays);
        if ($horizon <= 0) {
            throw new AiException('feature_disabled');
        }

        return Cache::lock('action-plan:'.$business->getKey(), 30)->block(10, fn () => DB::transaction(function () use ($business, $user, $report, $horizon) {
            $orgId = (int) $business->organization_id;
            $version = (int) ActionPlan::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())->max('version') + 1;
            ActionPlan::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
                ->where('status', 'active')->update(['status' => 'superseded']);

            $plan = new ActionPlan;
            $plan->forceFill([
                'organization_id' => $orgId,
                'business_id' => $business->getKey(),
                'business_intelligence_report_id' => $report?->getKey(),
                'created_by' => $user?->getKey(),
                'version' => $version,
                'status' => 'active',
                'horizon_days' => $horizon,
                'locale' => $report?->locale ?? ($business->locale ?: 'he'),
                'generated_at' => now(),
            ])->save();

            $recommendations = Recommendation::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
                ->whereIn('status', [RecommendationStatus::New->value, RecommendationStatus::Recurring->value])
                ->orderByDesc('priority_score')->orderBy('id')->limit(self::MAX_TASKS)->get();
            $today = CarbonImmutable::today();

            foreach ($recommendations as $rec) {
                $phase = $this->phase($rec, $horizon);
                $task = Task::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
                    ->where('fingerprint', 'rec:'.$rec->fingerprint)->first() ?? new Task;
                $isNew = ! $task->exists;
                $attributes = [
                    'organization_id' => $orgId,
                    'business_id' => $business->getKey(),
                    'action_plan_id' => $plan->getKey(),
                    'recommendation_id' => $rec->getKey(),
                    'fingerprint' => 'rec:'.$rec->fingerprint,
                    'title' => $rec->title,
                    'description' => $rec->solution,
                    'steps' => $rec->steps,
                    'phase' => $phase,
                    'priority' => $rec->priority,
                    'effort' => $rec->effort,
                    'evidence_ids' => $rec->evidence()->pluck('evidence_key')->all(),
                    'verification_method' => $rec->verification_method,
                ];
                if ($isNew) {
                    $attributes['status'] = TaskStatus::Pending;
                }
                if ($isNew || ! $task->due_date_user_set) {
                    $attributes['due_date'] = $today->addDays(self::PHASE_DAYS[$phase->value])->toDateString();
                }
                $task->forceFill($attributes)->save();
            }

            $this->audit->log('action_plan.generated', $plan, ['version' => $version, 'tasks' => $recommendations->count()], organizationId: $orgId, userId: $user?->getKey());

            return $plan;
        }));
    }

    /** @param array{status?: string, notes?: string|null, due_date?: string|null} $changes */
    public function updateTask(Task $task, User $user, array $changes): Task
    {
        $attributes = [];
        if (isset($changes['status'])) {
            $status = TaskStatus::from($changes['status']);
            $attributes['status'] = $status;
            if ($status === TaskStatus::Completed && $task->status !== TaskStatus::Completed) {
                $attributes += ['completed_at' => now(), 'completed_by' => $user->getKey(), 'completion_source' => 'user'];
            } elseif ($status !== TaskStatus::Completed) {
                $attributes += ['completed_at' => null, 'completed_by' => null, 'completion_source' => null, 'verified_at' => null];
            }
        }
        if (array_key_exists('notes', $changes)) {
            $attributes['notes'] = $changes['notes'];
        }
        if (array_key_exists('due_date', $changes)) {
            $attributes['due_date'] = $changes['due_date'];
            $attributes['due_date_user_set'] = $changes['due_date'] !== null;
        }
        $task->forceFill($attributes)->save();
        $this->audit->log('task.updated', $task, array_intersect_key($changes, array_flip(['status', 'due_date'])), organizationId: $task->organization_id, userId: $user->getKey());

        return $task;
    }

    public function activePlan(Business $business): ?ActionPlan
    {
        return $business->hasMany(ActionPlan::class)->where('status', 'active')->latest('version')->first();
    }

    private function phase(Recommendation $rec, int $horizon): TaskPhase
    {
        $phase = match (true) {
            $rec->priority === RecommendationPriority::Critical => TaskPhase::Week1,
            $rec->effort === Level::Low && $rec->impact !== Level::Low => TaskPhase::QuickWin,
            $rec->priority === RecommendationPriority::High => TaskPhase::Days30,
            $rec->priority === RecommendationPriority::Medium => TaskPhase::Days60,
            default => TaskPhase::Days90,
        };
        // Phases beyond the plan horizon move into the last phase the plan has.
        if (self::PHASE_DAYS[$phase->value] > $horizon) {
            $phase = $horizon >= 60 ? TaskPhase::Days60 : TaskPhase::Days30;
        }

        return $phase;
    }
}
