# Phase 3: AI Intelligence Engine, GEO Monitoring and Business Growth Advisor

Status: implemented on branch `claude/project-thread-6obi3h`, stacked on Phase 2 (PR 3). Everything runs
on the offline **fake** AI provider by default. No paid AI provider has been called; real drivers are
contract-tested with faked HTTP only.

## Goals
Turn the verified scan data of Phase 2 into explanations and next steps an Israeli SMB owner can act on:
a business intelligence report, competitor and reputation analysis, opportunities, prioritized
recommendations with evidence, an action plan with tasks, AI-assistant visibility monitoring (GEO), a
content studio for drafts, and a read-only advisor. Hebrew first, English second.

## Principles (non-negotiable)
1. **Evidence first.** Models only see the business context built from stored scan data. Every claim must
   cite an evidence id from that context; ids that do not exist are removed, and an answer that cites
   mostly unknown ids is rejected. Missing data stays missing.
2. **Fake by default.** Every route starts on the `fake` provider. Paid providers need
   `VISILUMO_PAID_APIS_ENABLED=true`, an enabled provider row, an enabled model with a verified price and a
   route pointing at it.
3. **Costs are bounded before the call.** Kill switch, feature switches, plan quotas, AI budgets (global
   daily/monthly, per organization, per business, per task) and a per-call cap are all checked and the
   estimate is reserved atomically before any request.
4. **No regeneration on page views.** Dashboards only read stored results. Reports are generated on an
   explicit request (or optionally after a scan) and identical requests reuse the stored report.
5. **Untrusted in, untrusted out.** Customer and third-party text goes only into data blocks
   (`PromptGuard`); model output is validated against a schema and escaped when rendered.
6. **The Visilumo score is not touched by AI.** AI visibility has its own score (docs/GEO_SCORING.md).

## Delivered modules
| Area | Code | Docs |
|---|---|---|
| Provider layer (OpenAI, Anthropic, Gemini, Fake), routing, validation, cost estimation | `app/Modules/Ai`, `app/Modules/Integrations/Providers/*Ai*`, `Fakes/FakeAi*` | AI_ARCHITECTURE.md, AI_PROVIDERS.md |
| Prompt management (versioned, drafts, publish, rollback, preview, fake test run) | `app/Modules/Ai/Prompts`, Filament `AiPromptVersionResource` | AI_PROMPTS.md |
| Business context + evidence ids | `app/Modules/Intelligence/BusinessContextBuilder.php` | AI_ARCHITECTURE.md |
| Intelligence report (intelligence, competitors, reputation, opportunities, recommendations, action plan) | `app/Modules/Intelligence` | AI_ARCHITECTURE.md |
| Recommendations + prioritization + verification | `app/Modules/Recommendations`, `app/Modules/ActionPlans` | RECOMMENDATIONS.md |
| Goals and preferences | `app/Modules/Businesses/BusinessGoalService.php` | BUSINESS_ADVISOR.md |
| GEO monitoring and AI visibility score | `app/Modules/Geo` | GEO_MONITORING.md, GEO_SCORING.md |
| Content studio (10 draft types) | `app/Modules/Content` | BUSINESS_ADVISOR.md |
| Read-only advisor | `app/Modules/Advisor` | BUSINESS_ADVISOR.md |
| Security | `PromptGuard`, `AiResponseValidator`, `SafeMarkdown`, `SafeLink` | AI_SECURITY.md |
| Costs | `AiCostEstimator`, `ApiBudgetService` (AI budgets), `AiSettings` | AI_COSTS.md |
| Super admin | `app/Filament` (group "AI") | AI_PROMPTS.md, AI_COSTS.md |

## Plan limits (data in `plans` / `plan_features`, checked only via EntitlementService)
| Feature | FREE | REPORT | PRO | BUSINESS | AGENCY |
|---|---|---|---|---|---|
| AI analyses / month (`monthly_ai_analyses`) | 1 (basic) | 1 (full) | 4 | 8 | 50 |
| Full analysis (`full_ai_analysis`) | no | yes | yes | yes | yes |
| AI competitor intelligence | no | yes | yes | yes | yes |
| Visible recommendations | 3 | all | all | all | all |
| Action plan horizon (days) | none | 30 | 90 | 90 | 90 |
| GEO questions per business | 1 | 3 | 5 | 15 | 25 |
| GEO providers per run | 1 | 1 | 2 | 3 | 3 |
| GEO samples per question | 1 | 1 | 2 | 2 | 3 |
| GEO answers / month (`monthly_ai_visibility_checks`) | 1 | 3 | 30 | 150 | 1000 |
| Advisor messages / month | 0 | 0 | 20 | 60 | 300 |
| Content drafts / month | 0 | 3 | 10 | 30 | 150 |
| AI budget / month (USD) | 0.05 | 0.50 | 2.00 | 6.00 | 30.00 |

## Out of scope (Phase 4 and later)
Auto-publishing anything, sending messages to customers or reviewers, Google Business Profile write access,
Perplexity (pricing could not be verified), live streaming answers, multi-turn tool use by the advisor,
payments for AI add-ons. See ROADMAP.md.

## How to try it locally
```bash
php artisan migrate --seed      # seeds prompts, AI models (paid ones disabled), fake routes, demo data
php artisan queue:work --tries=3
```
Log in as `owner@visilumo.test`, open a business, run a scan, then use the tabs AI overview, AI visibility,
Recommendations, Action plan, Content studio, Advisor and Goals. Everything is marked **Simulated** while the
fake provider is active.
