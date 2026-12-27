# AI providers

| Key | Driver | API | Status |
|---|---|---|---|
| `fake` | `FakeAiProvider` + `FakeAiResponder` | none (offline, deterministic, cost 0) | default everywhere; output labelled **Simulated** |
| `openai` | `OpenAiProvider` | Responses API `POST https://api.openai.com/v1/responses` | contract-tested with faked HTTP only |
| `anthropic` | `AnthropicAiProvider` | Messages API `POST https://api.anthropic.com/v1/messages`, header `anthropic-version` (`ANTHROPIC_API_VERSION`, default `2026-10-21`) | contract-tested with faked HTTP only |
| `gemini` | `GeminiAiProvider` | `POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent`, key in `x-goog-api-key` header | contract-tested with faked HTTP only |
| Perplexity | — | — | **not shipped**: pricing could not be verified from official sources (blocker) |

None of the real drivers has been called against a live API. They are built from the providers' official
API references and verified by `tests/Feature/Ai/AiProviderContractTest.php` (request shape, headers,
structured output, web search, citations, token usage and cost, refusals, and that every guard blocks
before a request is sent). Treat them as **untested against production** until a supervised live check.

## Capabilities
| | Structured output | Web search / grounding | Citations | Temperature |
|---|---|---|---|---|
| OpenAI | `text.format` json_schema | `tools: [{type: web_search}]` | `url_citation` annotations | per model (`supports_temperature` in AI models & prices) |
| Anthropic | `output_config.format` json_schema | tool `web_search_20260318` (max 3 uses) | text citations + search results | **no** (API version 2026-10-21 rejects sampling parameters; never sent) |
| Gemini | `generationConfig.responseJsonSchema` | `tools: [{google_search: {}}]` | `groundingMetadata.groundingChunks` | yes |

Only JSON-schema keywords all three accept are sent; lengths, patterns and item limits are enforced locally.

## Enabling a paid provider (production, by the owner only)
1. Set the key in `.env` (`OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, `GEMINI_API_KEY`) or in the admin
   provider settings (encrypted). Never commit keys.
2. `VISILUMO_PAID_APIS_ENABLED=true`.
3. Admin → API providers: enable the provider row and set its daily budget.
4. Admin → AI → AI models & prices: re-check the price against the official pricing page, update it, set
   `prices_checked_at`, enable the model.
5. Admin → AI → Task routes: point a task to the model (optionally a fallback). Start with one cheap task.
   The model list follows the chosen provider; models still disabled in step 4 are shown but cannot be chosen.
   GEO visibility checks do not use this: choose their providers and models in AI settings → GEO monitoring.
6. Admin → AI → AI settings: check the AI budgets and the kill switch.
7. Watch Admin → AI → AI executions and the cost widget. A failed or blocked call stores its exact cause in
   `error_code` as `code:detail`, with a hint under it. After a change in `.env` run `php artisan optimize`.

| `error_code` | Cause |
|---|---|
| `provider_unavailable:paid_apis_disabled` | step 2 is missing, or the config cache is old |
| `provider_unavailable:provider_disabled` | step 3 is missing |
| `provider_unavailable:model_disabled` | step 4 is missing |
| `provider_unavailable:not_configured` | step 1 is missing (nothing is sent or charged) |
| `provider_unavailable:api_kill_switch` | the API kill switch is on (separate from the AI kill switch) |
| `provider_error:http_429:credit_balance_exhausted` | the OpenAI account has no API credit (not retried) |
| `provider_error:…` | any other provider error: HTTP status plus an allowlisted reason (`OpenAiErrorReason`, `GoogleErrorReason`) |
| `invalid_output:truncated` | the model used all of `max_output_tokens` before answering |

## Seeded models (all paid models disabled)
Prices verified on 2026-12-16 from the official pricing pages (USD per 1M tokens, input / cached input / output):

| Provider | Model | Price | Web search |
|---|---|---|---|
| anthropic | claude-haiku-5-5 | 0.10 / 0.01 / 0.50 | $10 per 1,000 searches |
| anthropic | claude-sonnet-5-5 | 2.00 / 0.10 / 10.00 | $10 per 1,000 searches |
| openai | gpt-5.4-nano | 0.20 / 0.02 / 1.25 | $10 per 1,000 calls + search content tokens |
| openai | gpt-5.4-mini | 0.75 / 0.075 / 4.50 | $10 per 1,000 calls + search content tokens |
| openai | gpt-6.3-astra (verified 2026-12-27) | 8.00 / 0.40 / 40.00 up to 272K input tokens | $10 per 1,000 calls + search content tokens |
| gemini | gemini-3.1-flash-lite | 0.25 / — / 1.50 | Grounding: 5,000 prompts/month free, then $14 per 1,000 |
| gemini | gemini-3.6-flash | 0.75 / — / 3.75 (until 2026-12-31, then 1.50 / 7.50) | as above |

`gpt-6.3-astra` is a reasoning model (default effort `medium`). Reasoning tokens are billed as output and count
against `max_output_tokens`; OpenAI suggests reserving about 25,000 tokens to start with. The default routes (600–3,500 output
tokens) and the default cap of $0.05 per call (1,250 of its output tokens) are too low for it: raise both on the
route before using it, and check the AI budgets. Its cache writes ($10.00 per 1M tokens) are not counted by `AiCostEstimator`, so
recorded costs can be slightly below the invoice.

Prices change; they are data in `ai_models` and must be re-verified before enabling a model.
