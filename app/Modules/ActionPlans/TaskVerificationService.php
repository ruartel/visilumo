<?php

namespace App\Modules\ActionPlans;

use App\Enums\RecommendationStatus;
use App\Enums\TaskStatus;
use App\Models\Business;
use App\Models\Scan;
use App\Models\Task;
use App\Models\TaskVerification;

/**
 * Checks tasks against a new scan. A task tied to a rule recommendation is "verified" when that rule's
 * finding is gone from the new scan (its recommendation was resolved); "not_verified" when the owner marked it
 * done but the finding is still there. AI recommendations have no deterministic check: "inconclusive".
 * User completion (completion_source = user) and verified completion (verified_at) stay distinct.
 */
class TaskVerificationService
{
    public function verifyFromScan(Business $business, Scan $scan): int
    {
        $orgId = (int) $business->organization_id;
        $tasks = Task::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
            ->whereNotIn('status', [TaskStatus::Dismissed->value])->whereNull('verified_at')
            ->with(['recommendation' => fn ($q) => $q->withoutGlobalScopes()->where('organization_id', $orgId)])->get();
        $verified = 0;

        foreach ($tasks as $task) {
            $rec = $task->recommendation;
            if (! $rec) {
                continue;
            }
            $result = match (true) {
                $rec->source === 'rule' && $rec->status === RecommendationStatus::Resolved => 'verified',
                $rec->source === 'rule' && $task->status === TaskStatus::Completed => 'not_verified',
                $task->status === TaskStatus::Completed => 'inconclusive',
                default => null,
            };
            if ($result === null) {
                continue;
            }
            $row = new TaskVerification;
            $row->forceFill([
                'organization_id' => $orgId,
                'task_id' => $task->getKey(),
                'scan_id' => $scan->getKey(),
                'result' => $result,
                'details' => ['recommendation_status' => $rec->status->value, 'source' => $rec->source],
                'checked_at' => now(),
            ])->save();

            if ($result === 'verified') {
                $task->forceFill([
                    'verified_at' => now(),
                    'status' => TaskStatus::Completed,
                    'completed_at' => $task->completed_at ?? now(),
                    'completion_source' => $task->completion_source ?? 'verified',
                ])->save();
                $verified++;
            }
        }

        return $verified;
    }
}
