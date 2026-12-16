# GEO monitoring (AI assistant visibility)

GEO ("generative engine optimization") monitoring asks AI assistants the questions real customers ask
("which dentist in Haifa do you recommend?") and records whether, how and with which sources the business
and its competitors are mentioned.

## Method
1. **Questions** (`geo_queries`): suggested from the business category, city, services and keywords in
   Hebrew and English (`GeoQueryService::suggest`, deterministic templates; optional AI suggestions).
   The owner reviews, edits and activates them; nothing runs until a question is active. Types: local
   recommendation, best in category, service recommendation, comparison, problem solving, purchase intent,
   informational and **branded** (contains the business name). Generic questions that contain the business
   name are refused; branded questions are scored separately. Max 300 characters, plan limit per business.
2. **Run** (`GeoRunService::start`): kill switch, feature switch and plan checks; providers = admin GEO
   providers ∩ plan limit; samples per question = min(admin setting, plan); quota
   `monthly_ai_visibility_checks` consumed for every planned answer; one active run per business
   (unique `active_lock`). One `geo_responses` row per question × provider × sample, executed by
   `ExecuteGeoQueryJob` in a `Bus::batch`.
3. **Asking**: the question is sent **as a plain user question** (no business context, no Visilumo
   instructions that could lead the answer), through the provider's official API, with web search /
   grounding when enabled (`VISILUMO_GEO_WEB_SEARCH`). Each sample is a separate call (`sampleKey`,
   no reuse). We never scrape chat apps or Google result pages. API answers can differ from the consumer
   apps; this is stated in the UI.
4. **Mention detection** (`AiMentionDetectionService`): exact name (95), alias (85), domain in text (90),
   domain in citations (80); Hebrew one-letter prefixes (ה ב ל ו מ ש כ) handled; generic or very short
   names are marked **ambiguous** with confidence 40 and never count. Mention type from local cue words:
   recommendation, neutral, comparison, negative. Optional AI extraction of other businesses (off by
   default, costs one extra call per answer) can only return names that appear verbatim in the text.
5. **Scoring**: see GEO_SCORING.md. Failed answers are excluded and their quota is refunded.
6. **Retention**: raw answer text is kept for `response_text_days` (90) and then nulled; mentions, citations
   and scores are kept.

## Comparability
Every run stores a comparability key (method version, providers with their GEO models, samples per
question, active question ids with their versions, web search on/off). Trends compare only runs with the same key, so editing questions or switching
models starts a new series instead of producing a fake trend.

## Disclaimers shown to customers
AI answers vary between moments and users; results are estimates from repeated samples, not guarantees;
the order inside an answer is not a ranking; Visilumo does not control AI assistants. Simulated results
(fake provider) are labelled.
