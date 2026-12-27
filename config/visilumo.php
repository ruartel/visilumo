<?php

/*
| Visilumo application configuration.
| Runtime-editable values (kill switch, budgets, prices, limits) live in the database
| and are managed from the admin panel; values here are defaults/bootstrap only.
*/

return [

    'locales' => ['he', 'en'],

    /*
    | Provider drivers. Every driver defaults to "fake" (offline, free, Simulated data).
    | Real drivers: search=dataforseo, business_data=google_places, performance=pagespeed,
    | website_audit=native (Visilumo's own crawler, no paid API).
    | Any unknown driver fails fast at boot instead of silently calling a paid API.
    */
    'providers' => [
        'ai' => env('VISILUMO_AI_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'search' => env('VISILUMO_SEARCH_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'business_data' => env('VISILUMO_BUSINESS_DATA_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'website_audit' => env('VISILUMO_WEBSITE_AUDIT_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'performance' => env('VISILUMO_PERFORMANCE_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'payment' => env('VISILUMO_PAYMENT_DRIVER', 'fake'),
        'invoice' => env('VISILUMO_INVOICE_DRIVER', 'fake'),
    ],

    /*
    | Paid external requests must be explicitly enabled: this flag AND an enabled row in
    | provider_settings (admin panel) are both required before any paid call is made.
    | In the "testing" environment paid drivers can never be bound.
    */
    'paid_apis_enabled' => (bool) env('VISILUMO_PAID_APIS_ENABLED', false),

    /*
    | Credentials for real drivers. Values in provider_settings.credentials (encrypted, admin panel)
    | take precedence. Never commit real values.
    */
    'credentials' => [
        'google_places' => ['api_key' => env('GOOGLE_PLACES_API_KEY')],
        'google_pagespeed' => ['api_key' => env('GOOGLE_PAGESPEED_API_KEY')],
        'dataforseo' => ['login' => env('DATAFORSEO_LOGIN'), 'password' => env('DATAFORSEO_PASSWORD')],
        'openai' => ['api_key' => env('OPENAI_API_KEY')],
        'anthropic' => ['api_key' => env('ANTHROPIC_API_KEY')],
        'gemini' => ['api_key' => env('GEMINI_API_KEY')],
    ],

    'google_places' => [
        // Reviews are an Enterprise + Atmosphere field (higher SKU). Off by default.
        'include_reviews' => (bool) env('VISILUMO_PLACES_INCLUDE_REVIEWS', false),
    ],

    'dataforseo' => [
        // Verify codes with GET /v3/serp/google/locations and /v3/serp/google/languages before enabling.
        'location_codes' => ['IL' => (int) env('DATAFORSEO_LOCATION_CODE_IL', 2376)],
        'language_codes' => ['he' => 'he', 'en' => 'en'],
    ],

    /*
    | HTTP behaviour of provider drivers. Retries apply to connection errors, 429 and 5xx only,
    | with exponential backoff (base_ms * 2^attempt). rate_limits are requests per minute per provider.
    */
    'http' => [
        'connect_timeout' => 5,
        'timeouts' => ['default' => 20, 'google_pagespeed' => 90, 'dataforseo' => 60, 'openai' => 90, 'anthropic' => 90, 'gemini' => 90],
        'retries' => 2,
        'retry_base_ms' => 500,
        'rate_limits' => ['default' => 60, 'google_places' => 300, 'google_pagespeed' => 60, 'dataforseo' => 120],
    ],

    /*
    | Response caching (deduplication of identical requests). Only for providers whose terms allow it.
    | Google Places content may not be cached (only place IDs may be stored): keep it at 0.
    */
    'response_cache_minutes' => [
        'google_places' => 0,
        'google_pagespeed' => (int) env('VISILUMO_PAGESPEED_CACHE_MINUTES', 720),
        'dataforseo' => (int) env('VISILUMO_SEARCH_CACHE_MINUTES', 720),
    ],

    'cost_control' => [
        // Emergency stop for all paid outbound API calls. Overridable at runtime in admin.
        'kill_switch' => (bool) env('VISILUMO_API_KILL_SWITCH', false),
        // Global daily budget in micro-USD (1 USD = 1,000,000). NULL = no global cap.
        'daily_budget_micros' => env('VISILUMO_DAILY_API_BUDGET_MICROS') !== null
            ? (int) env('VISILUMO_DAILY_API_BUDGET_MICROS') : 5_000_000,
        // Global monthly budget in micro-USD. NULL = no monthly cap.
        'monthly_budget_micros' => env('VISILUMO_MONTHLY_API_BUDGET_MICROS') !== null
            ? (int) env('VISILUMO_MONTHLY_API_BUDGET_MICROS') : 100_000_000,
        // Hard cap for one scan in micro-USD (all providers together).
        'scan_budget_micros' => (int) env('VISILUMO_SCAN_BUDGET_MICROS', 500_000),
        // Reservations still open after this many minutes are settled at their estimate by api:reconcile.
        'stale_reservation_minutes' => 30,
    ],

    'billing' => [
        'currency' => 'ILS',
        'fake_webhook_secret' => env('VISILUMO_FAKE_WEBHOOK_SECRET', 'local-fake-webhook-secret'),
    ],

    'rate_limits' => [
        'business_writes_per_minute' => 30,
        // Each discovery search may call a paid listings API; capped per business per day.
        'discovery_searches_per_business_per_day' => (int) env('VISILUMO_DISCOVERY_DAILY_LIMIT', 20),
    ],

    'competitors' => [
        // Suggestions below this relevance (0-100, see docs/SCAN_ENGINE.md) are not shown.
        'min_relevance' => 40,
    ],

    'discovery' => [
        // Paid searches per automatic run (name, phone, other names); it stops early on a strong match.
        'max_name_lookups' => 3,
        'candidates_per_lookup' => 5,
        // Unselected candidates are deleted after this many days (provider caching terms).
        'candidate_retention_days' => 7,
        'max_keyword_suggestions' => 15,
    ],

    'scans' => [
        // Upper bound; the plan's max_results_per_query is applied on top.
        'search_depth' => 20,
        'max_competitor_suggestions' => 5,
        // Running scans not updated for this long are resumed once, then failed, by scans:recover-stale.
        'stale_after_minutes' => 60,
        'max_recoveries' => 1,
        'step_tries' => 3,
        'step_backoff_seconds' => [30, 120, 300],
        // Steps of each scan type (order is fixed by App\Enums\ScanStepKey).
        'profiles' => [
            'initial' => ['steps' => ['discover_business', 'fetch_business_details', 'collect_search_results', 'audit_website', 'fetch_pagespeed', 'discover_competitors', 'collect_competitor_metrics', 'normalize_results', 'calculate_score']],
            'full' => ['steps' => ['fetch_business_details', 'collect_search_results', 'audit_website', 'fetch_pagespeed', 'discover_competitors', 'collect_competitor_metrics', 'normalize_results', 'calculate_score']],
            'manual' => ['steps' => ['fetch_business_details', 'collect_search_results', 'audit_website', 'fetch_pagespeed', 'discover_competitors', 'collect_competitor_metrics', 'normalize_results', 'calculate_score']],
            'scheduled' => ['steps' => ['fetch_business_details', 'collect_search_results', 'audit_website', 'fetch_pagespeed', 'collect_competitor_metrics', 'normalize_results', 'calculate_score']],
            'free' => ['steps' => ['fetch_business_details', 'collect_search_results', 'audit_website', 'fetch_pagespeed', 'normalize_results', 'calculate_score'], 'max_keywords' => 3, 'max_pages' => 1, 'strategies' => ['mobile']],
            'competitor' => ['steps' => ['discover_competitors', 'collect_competitor_metrics', 'normalize_results']],
            'website_only' => ['steps' => ['audit_website', 'fetch_pagespeed', 'normalize_results', 'calculate_score']],
        ],
        'pagespeed_strategies' => ['mobile', 'desktop'],
        // Competitor metrics: PageSpeed on competitor sites costs one request per competitor and strategy.
        'competitor_pagespeed' => true,
        'competitor_audit_pages' => 1,
        // Directories, social networks and marketplaces are not competitors.
        'competitor_excluded_domains' => [
            'google.com', 'facebook.com', 'instagram.com', 'youtube.com', 'tiktok.com', 'linkedin.com',
            'wikipedia.org', 'waze.com', 'tripadvisor.com', 'yelp.com', 'x.com', 'twitter.com',
            'b144.co.il', 'd.co.il', 'zap.co.il', 'easy.co.il', 'rest.co.il', 'midrag.co.il', 'yad2.co.il',
        ],
        // Domains treated as directories for "directory search" evidence.
        'directory_domains' => ['b144.co.il', 'd.co.il', 'easy.co.il', 'zap.co.il', 'rest.co.il', 'midrag.co.il', 'tripadvisor.com', 'yelp.com'],
    ],

    /*
    | Native website audit. Page limits come from the plan (max_pages_per_audit); these are hard caps.
    */
    'website_audit' => [
        'user_agent' => 'VisilumoBot/1.0 (+https://visilumo.com/bot)',
        'max_pages' => 20,
        'max_depth' => 3,
        'max_redirects' => 5,
        'timeout_seconds' => 10,
        'connect_timeout_seconds' => 5,
        'max_total_seconds' => 120,
        'max_response_bytes' => 2_000_000,
        // Body is decoded by the HTTP client; this caps the decompressed size (zip-bomb protection).
        'max_decompressed_bytes' => 5_000_000,
        'max_link_checks' => 30,
        'allowed_ports' => [80, 443],
    ],

    /*
    | Visilumo Score (deterministic, no AI). Changing weights or formulas requires a new version so
    | history is only compared between scores of the same version.
    */
    'scoring' => [
        'version' => 'v2',
        'weights' => [
            'search' => 30,
            'profile_completeness' => 20,
            'website_technical' => 20,
            'reputation' => 15,
            'website_performance' => 10,
            'info_consistency' => 5,
        ],
        // Below this coverage (% of total weight with data) the score is shown as provisional.
        'min_coverage' => 60,
        // History deltas are shown only when both scores have at least this coverage and differ by at most max_coverage_gap.
        'max_coverage_gap' => 15,
    ],

    /*
    | Retention in days (NULL = keep). Provider content is kept only as long as provider terms allow;
    | see docs/DATA_RETENTION.md. Google Places content other than place IDs is cleared after
    | google_places_content_days (Google allows caching latitude/longitude for at most 30 days and does
    | not allow storing other Places content: set to 0 for the strictest reading).
    */
    'retention' => [
        'google_places_content_days' => (int) env('VISILUMO_PLACES_CONTENT_DAYS', 30),
        'search_results_days' => 180,
        'website_audit_pages_days' => 180,
        'provider_requests_days' => 90,
        'api_usage_logs_days' => 400,
        'scan_evidence_days' => 730,
        // Phase 3 (AI). Raw GEO answer text expires separately (visilumo.ai.geo.response_text_days).
        'ai_executions_days' => (int) env('VISILUMO_AI_EXECUTIONS_DAYS', 180),
        'advisor_messages_days' => (int) env('VISILUMO_ADVISOR_MESSAGES_DAYS', 365),
        'generated_contents_days' => (int) env('VISILUMO_GENERATED_CONTENT_DAYS', 730),
    ],

    /*
    | Estimated cost per provider operation in micro-USD, used only to RESERVE budget before a scan.
    | Real costs are recorded per call by each driver. Per-provider values can be overridden at runtime
    | in provider_settings.options.unit_costs. Fake drivers always cost 0. Unknown operations of a real
    | driver use 'unknown_operation' so a missing price never makes a paid call look free.
    */
    'cost_estimates' => [
        'unknown_operation' => 50_000,
        // Example: 'dataforseo' => ['search.query' => 2000]. Set prices from your provider contract;
        // they are not hard-coded because they change. Fill them in .env or in the admin panel.
        'operations' => [
            'google_places' => [
                'business.find' => env('VISILUMO_PRICE_PLACES_TEXT_SEARCH_MICROS') !== null ? (int) env('VISILUMO_PRICE_PLACES_TEXT_SEARCH_MICROS') : null,
                'business.get' => env('VISILUMO_PRICE_PLACES_DETAILS_MICROS') !== null ? (int) env('VISILUMO_PRICE_PLACES_DETAILS_MICROS') : null,
            ],
            'google_pagespeed' => [
                'performance.audit' => env('VISILUMO_PRICE_PAGESPEED_MICROS') !== null ? (int) env('VISILUMO_PRICE_PAGESPEED_MICROS') : null,
            ],
            'dataforseo' => [
                'search.query' => env('VISILUMO_PRICE_DATAFORSEO_SERP_MICROS') !== null ? (int) env('VISILUMO_PRICE_DATAFORSEO_SERP_MICROS') : null,
            ],
        ],
    ],

    /*
    | Phase 3: AI intelligence engine. See docs/AI_ARCHITECTURE.md, AI_PROVIDERS.md, AI_COSTS.md.
    | Model identifiers and prices are data (ai_models / ai_task_routes tables, admin panel); the values
    | below are only bootstrap defaults. Every route defaults to the free, offline "fake" provider.
    */
    'ai' => [
        // Default provider/model for every task until a route is configured in the admin panel.
        'default_provider' => env('VISILUMO_AI_PROVIDER', env('VISILUMO_AI_DRIVER', 'fake')),
        'default_model' => env('VISILUMO_AI_MODEL', 'fake-model-1'),

        // Emergency stop for ALL AI work (fake included). Runtime override: AiSettings (admin).
        'kill_switch' => (bool) env('VISILUMO_AI_KILL_SWITCH', false),

        // Feature switches (runtime-editable): expensive features can be disabled globally.
        'features' => [
            'intelligence' => true,
            'geo' => (bool) env('VISILUMO_AI_GEO_ENABLED', true),
            'advisor' => (bool) env('VISILUMO_AI_ADVISOR_ENABLED', true),
            'content' => (bool) env('VISILUMO_AI_CONTENT_ENABLED', true),
            // Generate an intelligence report automatically when a scan finishes (costs quota). Off by default.
            'auto_after_scan' => (bool) env('VISILUMO_AI_AUTO_AFTER_SCAN', false),
        ],

        // AI budgets in micro-USD on top of the shared API budgets (NULL = no cap).
        'budgets' => [
            'daily_micros' => env('VISILUMO_AI_DAILY_BUDGET_MICROS') !== null ? (int) env('VISILUMO_AI_DAILY_BUDGET_MICROS') : 2_000_000,
            'monthly_micros' => env('VISILUMO_AI_MONTHLY_BUDGET_MICROS') !== null ? (int) env('VISILUMO_AI_MONTHLY_BUDGET_MICROS') : 30_000_000,
            'business_monthly_micros' => env('VISILUMO_AI_BUSINESS_MONTHLY_BUDGET_MICROS') !== null ? (int) env('VISILUMO_AI_BUSINESS_MONTHLY_BUDGET_MICROS') : 2_000_000,
            // Optional daily cap per task type, e.g. ['geo_visibility_query' => 1_000_000].
            'task_daily_micros' => [],
            // Hard cap for one call when the route sets none.
            'default_max_cost_per_call_micros' => 50_000,
            // Conservative per-call estimate when a paid model has no configured price.
            'unknown_model_estimate_micros' => 50_000,
        ],

        // A successful execution with the same organization, task, prompt version, model and context hash
        // is reused instead of calling the provider again, for this many days. 0 = never reuse.
        'reuse_days' => (int) env('VISILUMO_AI_REUSE_DAYS', 30),

        'context' => [
            // Rough upper bound of the business context sent to a model (characters of JSON).
            'max_chars' => 24_000,
            'advisor_max_chars' => 12_000,
            'max_findings' => 30,
            'max_evidence' => 60,
            'max_competitors' => 5,
            'max_reviews' => 10,
            'max_text' => 300,
            'score_history' => 5,
        ],

        'advisor' => [
            'max_question_chars' => 1000,
            'recent_messages' => 4,
            'summary_after_messages' => 8,
        ],

        'geo' => [
            // Providers a GEO run may use, each with its own model and grounding mode (admin can edit the routes).
            'providers' => ['fake'],
            // Model per GEO provider (must also be an enabled ai_models row for paid providers).
            'models' => [
                'fake' => 'fake-model-1',
                'openai' => 'gpt-5.4-mini',
                'anthropic' => 'claude-haiku-5-5',
                'gemini' => 'gemini-3.1-flash-lite',
            ],
            // Ask grounded (web search) answers where the provider supports it; costs extra per search.
            'web_search' => (bool) env('VISILUMO_GEO_WEB_SEARCH', true),
            'samples_per_query' => 2,
            // Minimum valid (non-branded) observations before a GEO score is shown.
            'min_observations' => 5,
            // How long raw answer text is kept (days). 0 = never stored; mentions and citations are kept.
            'response_text_days' => 90,
            'max_query_chars' => 300,
            // Extract unknown businesses with an extra AI call per answer (costs money). Off by default.
            'ai_mention_extraction' => false,
            'method_version' => 'geo-v1',
        ],

        // Bootstrap routes per task (economy models for simple tasks). Admin routes (ai_task_routes) win.
        'routes' => [
            'business_summary' => ['max_input_tokens' => 6000, 'max_output_tokens' => 1200],
            'business_intelligence' => ['max_input_tokens' => 9000, 'max_output_tokens' => 3000],
            'competitor_analysis' => ['max_input_tokens' => 8000, 'max_output_tokens' => 2000],
            'reputation_analysis' => ['max_input_tokens' => 6000, 'max_output_tokens' => 2000],
            'opportunity_discovery' => ['max_input_tokens' => 8000, 'max_output_tokens' => 2000],
            'recommendations' => ['max_input_tokens' => 9000, 'max_output_tokens' => 3500],
            'action_plan' => ['max_input_tokens' => 6000, 'max_output_tokens' => 1500, 'is_enabled' => false],
            'keyword_suggestion' => ['max_input_tokens' => 4000, 'max_output_tokens' => 800],
            'content_generation' => ['max_input_tokens' => 5000, 'max_output_tokens' => 1500],
            'business_advisor' => ['max_input_tokens' => 7000, 'max_output_tokens' => 1000],
            'geo_query_generation' => ['max_input_tokens' => 3000, 'max_output_tokens' => 800],
            'geo_visibility_query' => ['max_input_tokens' => 500, 'max_output_tokens' => 800],
            'mention_extraction' => ['max_input_tokens' => 3000, 'max_output_tokens' => 600],
        ],

        // Anthropic Messages API version header (verify in the official docs before enabling).
        'anthropic_version' => env('ANTHROPIC_API_VERSION', '2026-10-21'),
    ],
];
