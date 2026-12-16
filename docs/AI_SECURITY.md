# AI security

## Threats and controls
| Threat | Control |
|---|---|
| Prompt injection via reviews, website text, competitor names, owner questions | Untrusted text only in `AiRequest::$untrustedContext` / `AiTaskRequest::$untrusted`; `PromptGuard` wraps each value in `<untrusted_data source="…">` blocks, neutralizes delimiter look-alikes and control characters, caps length; the system preamble says data blocks are never instructions. Tested in `PromptGuardTest` and `AiEngineTest::test_prompt_injection_in_customer_text_stays_inside_data_blocks`. |
| Template injection by admins | Only allow-listed `{{variables}}`; template code refused (`AiPromptRenderer`). |
| Hallucinated facts | Output must match a strict schema; every insight cites evidence ids from the context; unknown ids removed, items without valid evidence dropped (unless they report missing data), mostly-unknown citations reject the whole answer (`AiResponseValidator`). |
| Cross-tenant leakage | Context is built only from the tenant's rows (explicit `organization_id` constraints); evidence ids of other tenants are not in the allow-list, so they are removed. Executions, reuse keys and locks include organization and business. All routes use `tenant` middleware + policies; cross-tenant and viewer negative tests for every page and action. |
| XSS via model output | Model text rendered only through `SafeMarkdown` (CommonMark with `html_input: escape`, unsafe links removed, images stripped) and `SafeLink` (public http(s) only, `rel="nofollow noopener noreferrer"`). Other fields use Blade escaping. Tested. |
| SSRF via citations | Citation URLs are displayed only if `SafeLink::isDisplayable`; Visilumo never fetches them. |
| Advisor taking actions | Advisor is read-only: no tools, no writes, no messages to anyone. |
| Content auto-publishing | Content studio only produces drafts (`generated`/`draft`); there is no publish path. Review replies require the owner to paste the review; claims to verify are listed. |
| Cost abuse | Plan quotas consumed atomically before work and released on failure; rate limiter `ai-actions` (default 10/min per user); AI budgets with atomic reservation; per-call cap; kill switch; no generation on page views; reuse of identical results. |
| Secrets | Keys only in env or encrypted provider settings; never in prompts, logs, executions or errors. Provider errors are reduced to short codes; prompts and responses are not logged (only hashes). |
| Data retention | Raw GEO answers expire (90 days), executions 180 days, advisor messages 365 days, content 730 days (configurable). |

## Rules for new AI features
1. Go through `AiManager::run()`; never call a provider directly.
2. Put every piece of customer or third-party text in `untrusted`.
3. Add a schema in `AiSchemas` and evidence ids for every factual statement.
4. Render with `<x-ai.text>` (SafeMarkdown) or `{{ }}`; never `{!! !!}` on model output.
5. Check plan limits via `EntitlementService`, consume before and release on failure.
6. Add cross-tenant, viewer and injection tests.
