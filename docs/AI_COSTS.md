# AI costs

All amounts are integer micro-USD (`cost_micros`, 1 USD = 1,000,000). Prices are data (`ai_models`), never
code. The fake provider costs 0.

## Controls (in the order they apply)
1. **Kill switch** (`VISILUMO_AI_KILL_SWITCH` / Admin → AI settings) blocks every AI call, fake included.
2. **Feature switches** (intelligence, GEO, advisor, content, auto report after scan).
3. **Plan quotas** via `EntitlementService::consume()` (atomic), released when the work fails.
4. **No generation on page views**; identical report requests and identical AI calls are reused
   (`reuse_days`, default 30). GEO samples and content are never reused (each is a new observation/draft).
5. **Per-call cap**: route `max_cost_micros` or `default_max_cost_per_call_micros` (0.05 USD); the estimate
   uses the route's max input/output tokens and web-search price. Over the cap → fallback model or
   `cost_too_high`.
6. **Atomic budget reservation** (`ApiBudgetService`) of the estimate against: global API daily/monthly,
   provider daily, organization monthly API budget, **AI global daily** (default 2 USD), **AI global monthly**
   (30 USD), **AI per organization monthly** (plan `ai_budget_micros_per_month`), **AI per business
   monthly** (2 USD), optional per-task daily caps. Settled with the actual token cost afterwards; stale
   reservations are reconciled (`api:reconcile`).
7. **Kill on spend**: when a budget is exhausted, no fallback is tried.

## Estimated cost per unit
Assumptions (labelled, not measured on live APIs): input tokens = context size measured on the fake
provider × 1.5 for real Hebrew businesses; output = the route's **maximum** output tokens (upper bound;
real answers are usually shorter); GEO with web search assumes 1 search and ~5,000 tokens of search
results per answer. Prices: see AI_PROVIDERS.md (verified 2026-12-16).

| Unit | Tokens (in / out, upper bound) | Claude Haiku 5.5 | Gemini 3.1 Flash-Lite | GPT-5.4 mini | Claude Sonnet 5.5 |
|---|---|---|---|---|---|
| Basic analysis (summary + recommendations) | 12.8k / 4.7k | $0.004 | $0.010 | $0.031 | $0.073 |
| Full analysis (5 AI components; action plan has no AI call) | 26.5k / 12.5k | $0.009 | $0.025 | $0.076 | $0.178 |
| Advisor message | 4.3k / 1k | $0.001 | $0.003 | $0.008 | $0.019 |
| Content draft | 1k / 1.5k | $0.001 | $0.003 | $0.008 | $0.017 |
| GEO answer, no web search | 0.1k / 0.8k | $0.0004 | $0.001 | $0.004 | $0.008 |
| GEO answer, with web search | ~5k / 0.8k + 1 search | $0.011 | $0.001 within 5,000 free grounded prompts/month, then $0.015 | $0.017 | $0.028 |

**GEO cost per run** = questions × providers × samples × cost per answer. Example PRO run (5 questions ×
2 providers × 2 samples = 20 answers, web search on): about $0.22–0.34; without web search about $0.01–0.08.

## Maximum monthly AI cost per plan
Assumes every quota is fully used with upper-bound tokens, GEO with web search. "Economy" = Claude Haiku 5.5
for everything; "Quality" = Claude Sonnet 5.5 for analysis/advisor/content and Haiku 5.5 for GEO. The plan's
AI budget (`ai_budget_micros_per_month`) is a hard stop in both cases.

| Plan | Quotas (analyses / GEO answers / advisor / content) | Economy | Quality | Plan AI budget (hard cap) |
|---|---|---|---|---|
| FREE | 1 basic / 1 / 0 / 0 | $0.02 | $0.08 | $0.05 |
| REPORT | 1 full / 3 / 0 / 3 | $0.05 | $0.26 | $0.50 |
| PRO | 4 / 30 / 20 / 10 | $0.39 | $1.59 | $2.00 |
| BUSINESS | 8 / 150 / 60 / 30 | $1.80 | $4.70 | $6.00 |
| AGENCY | 50 / 1000 / 300 / 150 | $11.84 | $28.03 | $30.00 |

GEO with web search dominates the cost (search fees). Turning web search off cuts GEO cost by more than 90%
but measures ungrounded answers. These figures are estimates; real costs are recorded per call in
`ai_executions` and `api_usage_logs` and shown in Admin → AI (cost widget, executions).
