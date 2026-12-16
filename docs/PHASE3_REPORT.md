# Phase 3 delivery report

Branch `claude/project-thread-6obi3h`, PR #4, stacked on PR #3 (Phase 2). Date: 2026-12-16.

## 1. Summary
Phase 3 is implemented and runs end to end on the offline fake AI provider. It includes:
- evidence-based business intelligence reports (basic or full depth)
- competitor, reputation and opportunity analysis
- prioritized recommendations
- action plans that new scans verify
- GEO (AI-assistant visibility) monitoring with its own score
- a drafts-only content studio and a read-only advisor
- goals and preferences
- AI cost controls
- a super admin AI area

No paid API was called. The real OpenAI, Anthropic and Gemini drivers pass contract tests against faked HTTP, but **they have not been tested against the live APIs**.

## 2. Files
204 files changed, about 13,500 lines added. Main areas:
- `app/Modules/{Ai,Intelligence,Recommendations,ActionPlans,Geo,Content,Advisor}`
- `app/Modules/Integrations/Providers/*Ai*` and `Fakes/FakeAi*`
- `app/Enums` (12 new enums) and `app/Models` (24 new models)
- `app/Http/Controllers/Ai`, `app/Http/Requests/Ai`
- `app/Filament` (8 resources, AI settings page, cost widget)
- `resources/views/ai`, `lang/{he,en}/{ai,geo,advisor}.php`
- `database/seeders/AiSeeder.php`
- `tests/Unit/Ai`, `tests/Feature/Ai`, `tests/Feature/Admin/AiAdminTest.php`
- 10 new docs plus updated docs

## 3. Migrations
`2026_12_16_000001_phase3_ai_engine` (reversible, rollback checked) adds:
- ai_models, ai_task_routes, ai_prompts, ai_prompt_versions, ai_executions
- business_goals, business_preferences
- business_intelligence_reports, intelligence_findings, competitor_analyses, reputation_analyses, business_opportunities
- recommendations, recommendation_evidence
- action_plans, tasks, task_verifications
- geo_queries, geo_runs, geo_responses, geo_mentions, geo_scores
- generated_contents, advisor_conversations, advisor_messages
- new columns on api_usage_logs

## 4. Architecture decisions
- Every call goes through `AiManager`. Output schemas live in code and are authoritative; prompts are versioned data.
- Evidence ids are stable (`m.*`, `f.*`, `c.*`, `r.*`, `g.score`, `goal.*`, `b.*`). Ids that the context doesn't contain are removed, and an answer that cites mostly unknown ids is rejected.
- Priority, scores, plan logic and the action plan are deterministic. The model never sets them.
- The existing provider_settings, ProviderHttpClient, ApiBudgetService (with AI budgets added) and EntitlementService are reused.
- Each report component is its own job in a chain. A report with some failed components ends as partial. When no component succeeds, the quota is released.
- The report fingerprint excludes the report's own recommendations, so a repeated click reuses the same report.
- Each GEO sample is a separate call with no reuse. Branded questions are scored separately.
- Anthropic is called over raw HTTP through ProviderHttpClient. The PHP SDK is not used, so cost and budget control stays in one place.
- Perplexity is not shipped (its pricing could not be verified).

## 5. Routes (all `auth`, `verified`, `tenant`, policy `view` or `useAi`)
**Read:**
- `GET businesses/{b}/ai`, `/geo`, `/geo/runs/{run}`, `/recommendations`, `/plan`, `/content`, `/advisor`, `/goals`

**Writes** (throttle `business-writes`):
- `PUT goals`
- `POST geo/suggest`
- `POST|PUT|DELETE geo/queries/{q}` and `POST …/toggle`
- `PUT recommendations/{r}`
- `POST plan`, `PUT tasks/{t}`
- `PUT|DELETE content/{c}`

**AI actions** (throttle `ai-actions`, 10/min):
- `POST ai`, `POST geo/runs`, `POST geo/runs/{run}/cancel`, `POST content`, `POST advisor`

**Admin:** `/admin` AI group (super admin only).

## 6. Provider configuration
Defaults are fake everywhere. Paid seeded models are disabled. To enable one (see `docs/AI_PROVIDERS.md`):
1. Add the key.
2. Set `VISILUMO_PAID_APIS_ENABLED=true`.
3. Enable the provider row.
4. Re-verify the price and enable the model.
5. Point a route at the model.
6. Check the budgets.

## 7. Environment variables
- `VISILUMO_AI_PROVIDER`, `VISILUMO_AI_MODEL`
- `OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, `GEMINI_API_KEY`, `ANTHROPIC_API_VERSION`
- `VISILUMO_AI_KILL_SWITCH`, `VISILUMO_AI_{GEO,ADVISOR,CONTENT}_ENABLED`, `VISILUMO_AI_AUTO_AFTER_SCAN`
- `VISILUMO_AI_{DAILY,MONTHLY,BUSINESS_MONTHLY}_BUDGET_MICROS`, `VISILUMO_AI_REUSE_DAYS`
- `VISILUMO_GEO_WEB_SEARCH`
- `VISILUMO_AI_EXECUTIONS_DAYS`, `VISILUMO_ADVISOR_MESSAGES_DAYS`, `VISILUMO_GENERATED_CONTENT_DAYS`

## 8. Prompt management
There are 12 catalog prompts. Variables come from an allow-list, and template code is refused. In Filament a super admin can:
- create a draft
- edit it
- preview it
- test-run it (fake provider only)
- publish it (validated, audited)
- roll back to an earlier version

The prompt version is recorded on every output and is part of the report fingerprint.

## 9. GEO methodology
1. The owner approves the questions (he/en, eight types, branded handled separately).
2. Questions go to official APIs only, as plain questions with no business context, optionally grounded by web search.
3. Each question is sampled several times. Samples are never reused.
4. Mentions are matched by exact name, alias, domain or citation domain, with Hebrew prefixes handled. Generic names count as ambiguous and are not scored.
5. Mention type comes from cue words.
6. Failed answers are refunded.
7. Raw answer text expires after 90 days.
8. Trends compare only runs with the same comparability key.

## 10. Scoring formulas
- AI visibility (`geo-v1`): `round(0.5×mention + 0.3×recommendation + 0.2×citation)` over valid non-branded answers. It is NULL with `insufficient_data` when there are fewer than 5 valid answers. It never changes the Visilumo score.
- Recommendation priority: `impact×10 + severity×8 + (4−effort)×4 + confidence×2 + 6 (goal)`. Critical comes only from a linked critical finding; high is 60 or more, medium 40 or more.

## 11. Queue and scheduler
- Database queue: report job chain, GEO `Bus::batch`.
- Schedule: `ai:recover-stale` every 15 minutes, `visilumo:prune` daily (AI retention), plus the Phase 2 commands.

## 12. Test results
`php artisan test`: **267 passed, 1,124 assertions** (PHP 8.4.11, MySQL 8). `migrate:fresh --seed` and rollback were checked. Pint is clean.

## 13. Limitations and blockers
- The real AI drivers have not been tested against the live APIs. That needs keys and a supervised call.
- Perplexity has no driver because its pricing could not be verified.
- API answers can differ from the consumer AI apps.
- Reviews are a sample only and are available only if the Phase 2 Places reviews setting is on.
- Not included (Phase 4): billing, PDF report, scheduled GEO runs and e-mail notifications.
- PR #3 must merge first.

## 14. Security
- **Prompt injection:** customer and third-party text goes only into untrusted data blocks (`PromptGuard`). Tested.
- **Model output:** validated against a schema with evidence filtering.
- **Rendering:** SafeMarkdown and SafeLink, with HTML escaped and unsafe links and images removed. Tested.
- **Isolation:** tenant isolation plus cross-tenant and viewer negative tests on every page and action.
- **Content and advisor:** the advisor is read-only, and the content studio produces drafts only.
- **Abuse limits:** rate limiter, quotas, budgets and kill switch.
- **Secrets and data:** keys only in env or encrypted settings; no prompts are logged; audit entries on admin changes.

## 15. Estimated cost per analysis
These are upper bounds: output is assumed to hit the maximum tokens, and input is 1.5× the size measured on the fake provider.

| Analysis | Claude Haiku 5.5 | Gemini 3.1 Flash-Lite | GPT-5.4 mini | Claude Sonnet 5.5 |
|---|---|---|---|---|
| Basic | $0.004 | $0.010 | $0.031 | $0.073 |
| Full | $0.009 | $0.025 | $0.076 | $0.178 |

## 16. GEO cost per run
Cost per answer with web search:

| Model | Per answer |
|---|---|
| Claude Haiku 5.5 | about $0.011 |
| GPT-5.4 mini | about $0.017 |
| Gemini 3.1 Flash-Lite | about $0.001 within 5,000 free grounded prompts a month, then about $0.015 |

Without web search an answer costs $0.0004 to $0.004. A typical PRO run (20 answers) costs about $0.22–0.34 with web search and about $0.01–0.08 without.

## 17. Maximum monthly AI cost per plan
Estimates with every quota fully used. Economy uses Haiku for everything. Quality uses Sonnet for analysis, advisor and content, and Haiku for GEO. Each plan's AI budget is a hard cap.

| Plan | Economy | Quality | Hard cap |
|---|---|---|---|
| FREE | $0.02 | $0.08 | $0.05 |
| REPORT | $0.05 | $0.26 | $0.50 |
| PRO | $0.39 | $1.59 | $2.00 |
| BUSINESS | $1.80 | $4.70 | $6.00 |
| AGENCY | $11.84 | $28.03 | $30.00 |

Prices were verified 2026-12-16. The token sizes are labelled assumptions; see `docs/AI_COSTS.md`.

## 18. Phase 4 plan
1. Supervised live verification of each provider.
2. Billing with AI add-ons.
3. Free report funnel and Hebrew PDF.
4. E-mail notifications.
5. Scheduled GEO runs with trend charts and budget alerts.
6. Perplexity once its pricing can be verified.
7. Team invitations and super-admin MFA.
8. Review trends and competitor alerts.
