# Recommendations, action plan and verification

## Sources
* **Rule-based** (`RecommendationService::syncFromScan`): one recommendation per scan finding, after every
  finished scan and at the start of each report. No AI needed; works on every plan.
* **AI** (`RecommendationService::generateAi`, task `recommendations`): extra recommendations from the
  business context. Each must cite evidence ids; it is linked to the evidence in `recommendation_evidence`.
  Fingerprint = category + hash of the cited evidence, so the same advice is updated instead of duplicated;
  AI items that duplicate a rule-based recommendation's finding are skipped.

Every recommendation has: category (seo, geo, website, performance, reputation, local_visibility, content,
conversion, business_profile, competitor_strategy), title, why (plain language), steps, impact / effort /
confidence (high/medium/low), estimated cost range, verification method, provenance and evidence.

## Priority (deterministic, `RecommendationPrioritizer`)
```
score = impact×10 + linked_finding_severity×8 + (4 − effort)×4 + confidence×2 + 6 if it serves an owner goal
        (high=3, medium=2, low=1; severity critical=4, high=3, medium=2, low=1, none=0)
priority = critical  if linked to a critical finding (never from AI alone)
           high      if score ≥ 60
           medium    if score ≥ 40
           low       otherwise
```
The model never sets the priority.

## Lifecycle
`new` → `recurring` (seen again in a later scan) → `resolved` (finding gone in a new scan) or
`dismissed` / `not_applicable` (owner). Dismissed stays dismissed. Free plan shows the top 3
(`max_visible_recommendations`).

## Action plan (`ActionPlanService`, deterministic, no AI call)
* Horizon from the plan (`action_plan_horizon_days`: 30 or 90). Regenerating supersedes the active plan.
* Tasks from open recommendations (max 30, by priority score). Task fingerprint = recommendation
  fingerprint, so **status, notes and user-set due dates survive regeneration**.
* Phase: critical → week 1; low effort and not low impact → quick win; high → 30 days; medium → 60 days;
  else 90 days (clamped to the horizon).

## Verification (`TaskVerificationService`)
After each scan, open tasks are checked: a rule-based task whose finding is gone (its recommendation was
resolved) → `verified` (task completed, `verified_at` set); a rule-based task the owner marked done while the
finding is still present → `not_verified`; a completed task from an AI recommendation, which has no
deterministic check → `inconclusive`. Each check is a `task_verifications` row. User completion
(`completion_source = user`) and verified completion (`verified_at`) stay distinct.
