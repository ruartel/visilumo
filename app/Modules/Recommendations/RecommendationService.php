<?php

namespace App\Modules\Recommendations;

use App\Enums\AiTaskType;
use App\Enums\BusinessGoalType;
use App\Enums\Feature;
use App\Enums\FindingSeverity;
use App\Enums\FindingStatus;
use App\Enums\Level;
use App\Enums\RecommendationCategory;
use App\Enums\RecommendationStatus;
use App\Models\Business;
use App\Models\IntelligenceReport;
use App\Models\Organization;
use App\Models\Recommendation;
use App\Models\RecommendationEvidence;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\User;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Intelligence\Data\BusinessContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Personalized recommendations from two sources:
 *  - rule: one per open Phase 2 finding (deterministic, free, created after every scan);
 *  - ai:   validated model suggestions that cite this business's evidence.
 *
 * Deduplication: each recommendation has a stable fingerprint per business ("rule:<rule>" or
 * "ai:<category>:<evidence hash>"); an AI suggestion citing a finding that already has a rule
 * recommendation is skipped. Lifecycle across scans: new → recurring (seen again) → resolved (finding gone)
 * or dismissed (by the owner, kept dismissed) / not_applicable. Priority is always deterministic.
 */
class RecommendationService
{
    private const CATEGORY_MAP = [
        'website' => RecommendationCategory::Website,
        'performance' => RecommendationCategory::Performance,
        'conversion' => RecommendationCategory::Conversion,
        'search' => RecommendationCategory::Seo,
        'profile' => RecommendationCategory::BusinessProfile,
        'reputation' => RecommendationCategory::Reputation,
        'consistency' => RecommendationCategory::LocalVisibility,
    ];

    private const VERIFY_MAP = [
        'website' => 'repeat_website_audit', 'conversion' => 'repeat_website_audit', 'performance' => 'repeat_pagespeed',
        'search' => 'repeat_scan', 'profile' => 'check_listing', 'consistency' => 'check_listing', 'reputation' => 'check_listing',
    ];

    public function __construct(
        private readonly RecommendationPrioritizer $prioritizer,
        private readonly AiManager $ai,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /** Creates/updates rule-based recommendations for the scan's open findings and resolves those whose finding is gone. */
    public function syncFromScan(Business $business, Scan $scan, ?IntelligenceReport $report = null): int
    {
        $orgId = (int) $business->organization_id;
        $goals = $this->goals($business);
        $locale = $business->locale ?: 'he';
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            $findings = ScanFinding::withoutGlobalScopes()->where('organization_id', $orgId)->where('scan_id', $scan->getKey())
                ->where('status', '!=', FindingStatus::Dismissed->value)->get();
            $seen = [];

            foreach ($findings as $finding) {
                if ($finding->severity === FindingSeverity::Info) {
                    continue;
                }
                $fingerprint = 'rule:'.$finding->rule;
                $seen[] = $fingerprint;
                $category = self::CATEGORY_MAP[$finding->category] ?? RecommendationCategory::Website;
                $impact = match ($finding->severity) {
                    FindingSeverity::Critical, FindingSeverity::High => Level::High,
                    FindingSeverity::Medium => Level::Medium,
                    default => Level::Low,
                };
                $effort = Level::from($finding->effort->value);
                $goal = $this->goalFor($category, $goals);
                [$priority, $score] = $this->prioritizer->prioritize($impact, $effort, Level::High, $finding->severity, $goal !== null);

                $rec = $this->upsert($business, $scan, $report, $fingerprint, [
                    'source' => 'rule',
                    'category' => $category,
                    'priority' => $priority,
                    'priority_score' => $score,
                    'impact' => $impact,
                    'effort' => $effort,
                    'confidence' => Level::High,
                    'locale' => $locale,
                    'title' => mb_substr($finding->title(), 0, 200),
                    'problem' => $finding->description(),
                    'why_it_matters' => __('ai.recommendations.why.'.$category->value),
                    'solution' => $finding->action(),
                    'steps' => [$finding->action(), __('ai.recommendations.verify_step.'.(self::VERIFY_MAP[$finding->category] ?? 'repeat_scan'))],
                    'cost_range' => $effort === Level::High ? 'medium' : 'free',
                    'tech_level' => $category === RecommendationCategory::Website || $category === RecommendationCategory::Performance ? 'intermediate' : 'basic',
                    'verification_method' => self::VERIFY_MAP[$finding->category] ?? 'repeat_scan',
                    'goal' => $goal,
                ]);

                $this->attachEvidence($rec, array_merge(
                    [['key' => 'f.'.$finding->rule, 'source' => 'scan_finding', 'label' => $finding->title(), 'value' => $finding->severity->value, 'availability' => 'available', 'scan_finding_id' => $finding->getKey(), 'collected_at' => $finding->created_at]],
                    array_map(fn ($e) => [
                        'key' => 'm.'.strtolower((string) ($e['metric'] ?? '')), 'source' => 'scan_result', 'label' => (string) ($e['metric'] ?? ''),
                        'value' => $e['value'] ?? null, 'availability' => $e['availability'] ?? null, 'scan_result_id' => $e['result_id'] ?? null,
                        'collected_at' => $e['collected_at'] ?? null,
                    ], array_filter((array) $finding->evidence, 'is_array')),
                ));
            }

            // Rule recommendations whose finding disappeared in this scan are resolved (verified by the scan).
            Recommendation::withoutGlobalScopes()->where('organization_id', $orgId)->where('business_id', $business->getKey())
                ->where('source', 'rule')->whereNotIn('fingerprint', $seen ?: [''])
                ->whereIn('status', [RecommendationStatus::New->value, RecommendationStatus::Recurring->value])
                ->update(['status' => RecommendationStatus::Resolved->value, 'resolved_at' => now(), 'updated_at' => now()]);

            return count($seen);
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * AI recommendations for a report. Returns how many were stored (0 when AI recommendations are not in the plan).
     *
     * @throws AiException
     */
    public function generateAi(IntelligenceReport $report, BusinessContext $context, ?User $user = null): int
    {
        $business = $report->business()->withoutGlobalScopes()->where('organization_id', $report->organization_id)->firstOrFail();
        $organization = Organization::query()->findOrFail($report->organization_id);
        if (! $this->entitlements->enabled($organization, Feature::AiRecommendations)) {
            return 0;
        }

        $result = $this->ai->run(new AiTaskRequest(
            task: AiTaskType::Recommendations,
            business: $business,
            user: $user,
            scanId: $report->scan_id,
            context: $context->data,
            locale: $report->locale,
            evidenceIds: $context->evidenceIds(),
        ));

        $scan = $report->scan_id ? Scan::withoutGlobalScopes()->where('organization_id', $report->organization_id)->find($report->scan_id) : null;
        $ruleFingerprints = Recommendation::withoutGlobalScopes()->where('organization_id', $report->organization_id)
            ->where('business_id', $business->getKey())->where('source', 'rule')->pluck('fingerprint')->all();
        $goals = $this->goals($business);
        $stored = 0;

        foreach ((array) ($result->output['recommendations'] ?? []) as $item) {
            $evidence = (array) $item['evidence_ids'];
            // Duplicate of a rule recommendation (cites the same finding): the rule version wins.
            $duplicate = array_filter($evidence, fn ($id) => str_starts_with($id, 'f.') && in_array('rule:'.substr($id, 2), $ruleFingerprints, true));
            if ($duplicate !== []) {
                continue;
            }
            $category = RecommendationCategory::from($item['category']);
            sort($evidence);
            $fingerprint = 'ai:'.$category->value.':'.substr(sha1(implode('|', $evidence)), 0, 16);
            $linked = $this->linkedSeverity($evidence, $context);
            $goal = $item['goal'] ?? null;
            $goal = $goal && in_array($goal, $goals, true) ? $goal : $this->goalFor($category, $goals);
            [$priority, $score] = $this->prioritizer->prioritize(Level::from($item['impact']), Level::from($item['effort']), Level::from($item['confidence']), $linked, $goal !== null);

            $rec = $this->upsert($business, $scan, $report, $fingerprint, [
                'source' => 'ai',
                'ai_execution_id' => $result->execution->getKey(),
                'category' => $category,
                'priority' => $priority,
                'priority_score' => $score,
                'impact' => Level::from($item['impact']),
                'effort' => Level::from($item['effort']),
                'confidence' => Level::from($item['confidence']),
                'locale' => $report->locale,
                'title' => $item['title'],
                'problem' => $item['problem'],
                'why_it_matters' => $item['business_impact'],
                'solution' => $item['recommended_action'],
                'steps' => array_values(array_filter((array) $item['implementation_steps'])),
                'cost_range' => $item['cost_range'],
                'tech_level' => $item['tech_level'],
                'verification_method' => $item['verification_method'],
                'goal' => $goal,
            ]);
            $this->attachEvidence($rec, array_map(fn ($id) => ['key' => $id] + ($context->evidence[$id] ?? []), $evidence));
            $stored++;
        }

        return $stored;
    }

    /** @return Collection<int, Recommendation> Active recommendations, highest priority first, limited by the plan. */
    public function visible(Business $business): Collection
    {
        $limit = $this->entitlements->limit(Organization::query()->findOrFail($business->organization_id), Feature::MaxVisibleRecommendations);

        return $business->recommendations()
            ->whereIn('status', [RecommendationStatus::New->value, RecommendationStatus::Recurring->value])
            ->with('evidence')
            ->orderByDesc('priority_score')->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit($limit))
            ->get();
    }

    public function hiddenCount(Business $business): int
    {
        $total = $business->recommendations()->whereIn('status', [RecommendationStatus::New->value, RecommendationStatus::Recurring->value])->count();

        return max(0, $total - $this->visible($business)->count());
    }

    public function setStatus(Recommendation $recommendation, RecommendationStatus $status, User $user): Recommendation
    {
        $recommendation->forceFill([
            'status' => $status,
            'dismissed_at' => $status === RecommendationStatus::Dismissed ? now() : null,
            'resolved_at' => $status === RecommendationStatus::Resolved ? now() : null,
        ])->save();
        $this->audit->log('recommendation.status', $recommendation, ['status' => $status->value], organizationId: $recommendation->organization_id, userId: $user->getKey());

        return $recommendation;
    }

    /** @param array<string, mixed> $attributes */
    private function upsert(Business $business, ?Scan $scan, ?IntelligenceReport $report, string $fingerprint, array $attributes): Recommendation
    {
        $rec = Recommendation::withoutGlobalScopes()->where('organization_id', $business->organization_id)
            ->where('business_id', $business->getKey())->where('fingerprint', $fingerprint)->first();

        if (! $rec) {
            $rec = new Recommendation;
            $rec->forceFill([
                'organization_id' => $business->organization_id,
                'business_id' => $business->getKey(),
                'fingerprint' => $fingerprint,
                'status' => RecommendationStatus::New,
                'first_seen_scan_id' => $scan?->getKey(),
                'times_seen' => 1,
            ]);
        } else {
            $newScan = $scan && (int) $rec->last_seen_scan_id !== (int) $scan->getKey();
            $status = match ($rec->status) {
                RecommendationStatus::Dismissed => RecommendationStatus::Dismissed, // the owner's decision stands
                RecommendationStatus::New => $newScan ? RecommendationStatus::Recurring : RecommendationStatus::New,
                default => RecommendationStatus::Recurring,
            };
            $rec->forceFill(['status' => $status, 'times_seen' => $rec->times_seen + ($newScan ? 1 : 0), 'resolved_at' => null]);
        }

        $rec->forceFill($attributes + [
            'last_seen_scan_id' => $scan?->getKey() ?? $rec->last_seen_scan_id,
            'business_intelligence_report_id' => $report?->getKey() ?? $rec->business_intelligence_report_id,
        ])->save();

        return $rec;
    }

    /** @param list<array<string, mixed>> $items */
    private function attachEvidence(Recommendation $rec, array $items): void
    {
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '' || ! preg_match('/^[a-z0-9][a-z0-9_.\-]{0,119}$/', $key)) {
                continue;
            }
            $row = RecommendationEvidence::withoutGlobalScopes()->where('organization_id', $rec->organization_id)
                ->where('recommendation_id', $rec->getKey())->where('evidence_key', $key)->first() ?? new RecommendationEvidence;
            $row->forceFill([
                'organization_id' => $rec->organization_id,
                'recommendation_id' => $rec->getKey(),
                'evidence_key' => $key,
                'source' => mb_substr((string) ($item['source'] ?? 'context'), 0, 32),
                'label' => mb_substr((string) ($item['label'] ?? $key), 0, 255),
                'value' => $item['value'] ?? null,
                'availability' => $item['availability'] ?? null,
                'scan_result_id' => $item['scan_result_id'] ?? null,
                'scan_finding_id' => $item['scan_finding_id'] ?? null,
                'collected_at' => isset($item['collected_at']) ? Carbon::parse($item['collected_at']) : null,
            ])->save();
        }
    }

    /** @param list<string> $evidence */
    private function linkedSeverity(array $evidence, BusinessContext $context): ?FindingSeverity
    {
        $best = null;
        foreach ($evidence as $id) {
            if (str_starts_with($id, 'f.') && ($context->evidence[$id]['source'] ?? null) === 'scan_finding') {
                $severity = FindingSeverity::tryFrom((string) $context->evidence[$id]['value']);
                if ($severity && ($best === null || $severity->rank() < $best->rank())) {
                    $best = $severity;
                }
            }
        }

        return $best;
    }

    /** @return list<string> */
    private function goals(Business $business): array
    {
        return $business->goals()->withoutGlobalScopes()->where('organization_id', $business->organization_id)->pluck('goal')
            ->map(fn ($g) => $g instanceof BusinessGoalType ? $g->value : (string) $g)->all();
    }

    /** @param list<string> $goals */
    private function goalFor(RecommendationCategory $category, array $goals): ?string
    {
        $map = [
            'phone_inquiries' => ['conversion', 'business_profile', 'local_visibility'],
            'website_traffic' => ['seo', 'content', 'performance', 'website'],
            'local_visibility' => ['local_visibility', 'business_profile', 'seo'],
            'ai_visibility' => ['geo', 'content'],
            'reputation' => ['reputation'],
            'appointments' => ['conversion', 'website'],
            'new_cities' => ['local_visibility', 'content', 'seo'],
            'conversion' => ['conversion', 'website', 'performance'],
        ];
        foreach ($goals as $goal) {
            if (in_array($category->value, $map[$goal] ?? [], true)) {
                return $goal;
            }
        }

        return null;
    }
}
