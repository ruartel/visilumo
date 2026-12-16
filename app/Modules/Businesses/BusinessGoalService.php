<?php

namespace App\Modules\Businesses;

use App\Models\Business;
use App\Models\BusinessGoal;
use App\Models\BusinessPreference;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Business goals and preferences: used to personalize recommendations, action plans and AI answers. */
class BusinessGoalService
{
    public const BUDGETS = ['none', 'under_500', '500_2000', '2000_5000', 'over_5000'];

    public const WEEKLY_TIME = ['under_1h', '1_3h', '3_8h', 'over_8h'];

    public const TECH_LEVELS = ['none', 'basic', 'intermediate', 'advanced'];

    public const CHANNELS = ['website', 'google_business_profile', 'social', 'whatsapp', 'phone', 'email', 'directories'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function save(Business $business, User $user, array $data): void
    {
        DB::transaction(function () use ($business, $data) {
            $orgId = (int) $business->organization_id;
            $goals = (array) ($data['goals'] ?? []);
            BusinessGoal::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
                ->whereNotIn('goal', array_keys($goals))->delete();
            foreach ($goals as $goal => $priority) {
                $row = BusinessGoal::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())->where('goal', $goal)->first() ?? new BusinessGoal;
                $row->forceFill(['organization_id' => $orgId, 'business_id' => $business->getKey(), 'goal' => $goal, 'priority' => (int) $priority])->save();
            }

            $pref = BusinessPreference::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())->first() ?? new BusinessPreference;
            $pref->forceFill([
                'organization_id' => $orgId,
                'business_id' => $business->getKey(),
                'budget_range' => $data['budget_range'] ?? null,
                'weekly_time' => $data['weekly_time'] ?? null,
                'tech_level' => $data['tech_level'] ?? null,
                'channels' => array_values((array) ($data['channels'] ?? [])),
                'target_audience' => $data['target_audience'] ?? null,
                'main_services' => $this->lines($data['main_services'] ?? null),
                'growth_areas' => $this->lines($data['growth_areas'] ?? null),
            ])->save();
        });
        $this->audit->log('business.goals_updated', $business, ['goals' => array_keys((array) ($data['goals'] ?? []))], organizationId: $business->organization_id, userId: $user->getKey());
    }

    /** @return list<string> */
    private function lines(?string $text): array
    {
        return array_slice(array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 80), preg_split('/[\r\n,]+/', (string) $text) ?: []))), 0, 10);
    }
}
