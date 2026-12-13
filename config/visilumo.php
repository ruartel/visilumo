<?php

/*
| Visilumo application configuration.
| Runtime-editable values (kill switch, budgets, prices, limits) live in the database
| and are managed from the admin panel; values here are defaults/bootstrap only.
*/

return [

    'locales' => ['he', 'en'],

    /*
    | Provider drivers. Phase 1 ships only "fake" drivers. Real drivers are added in
    | Phase 2 after verifying each provider's official documentation and terms.
    | Any unknown driver fails fast at boot instead of silently calling a paid API.
    */
    'providers' => [
        'ai' => env('VISILUMO_AI_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'search' => env('VISILUMO_SEARCH_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'business_data' => env('VISILUMO_BUSINESS_DATA_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'website_audit' => env('VISILUMO_WEBSITE_AUDIT_DRIVER', env('VISILUMO_PROVIDER_DRIVER', 'fake')),
        'payment' => env('VISILUMO_PAYMENT_DRIVER', 'fake'),
        'invoice' => env('VISILUMO_INVOICE_DRIVER', 'fake'),
    ],

    'cost_control' => [
        // Emergency stop for all paid outbound API calls. Overridable at runtime in admin.
        'kill_switch' => (bool) env('VISILUMO_API_KILL_SWITCH', false),
        // Global daily budget in micro-USD (1 USD = 1,000,000). NULL = no global cap.
        'daily_budget_micros' => env('VISILUMO_DAILY_API_BUDGET_MICROS') !== null
            ? (int) env('VISILUMO_DAILY_API_BUDGET_MICROS') : 5_000_000,
    ],

    'billing' => [
        'currency' => 'ILS',
        'fake_webhook_secret' => env('VISILUMO_FAKE_WEBHOOK_SECRET', 'local-fake-webhook-secret'),
    ],

    'rate_limits' => [
        'business_writes_per_minute' => 30,
        // Each discovery search may call a paid listings API; capped per business per day.
        'discovery_searches_per_business_per_day' => (int) env('VISILUMO_DISCOVERY_DAILY_LIMIT', 10),
    ],

    'discovery' => [
        // How many names (official + alternatives) are searched per discovery run.
        'max_name_lookups' => 3,
        'candidates_per_lookup' => 5,
        // Unselected candidates are deleted after this many days (provider caching terms).
        'candidate_retention_days' => 7,
        'max_keyword_suggestions' => 15,
    ],

    'scans' => [
        'search_depth' => 20,
        'website_strategy' => 'mobile',
        'max_competitor_suggestions' => 5,
        // Running scans not updated for this long are failed by scans:recover-stale.
        'stale_after_minutes' => 60,
        // Directories, social networks and marketplaces are not competitors.
        'competitor_excluded_domains' => [
            'google.com', 'facebook.com', 'instagram.com', 'youtube.com', 'tiktok.com', 'linkedin.com',
            'wikipedia.org', 'waze.com', 'tripadvisor.com', 'yelp.com', 'x.com', 'twitter.com',
            'b144.co.il', 'd.co.il', 'zap.co.il', 'easy.co.il', 'rest.co.il', 'midrag.co.il', 'yad2.co.il',
        ],
    ],

    /*
    | Estimated cost per provider operation in micro-USD, used only to RESERVE budget before a scan.
    | Real costs are recorded per call by each driver. Per-provider values can be overridden at runtime
    | in provider_settings.options.unit_costs. Fake drivers always cost 0. Unknown operations of a real
    | driver use 'unknown_operation' so a missing price never makes a paid call look free.
    */
    'cost_estimates' => [
        'unknown_operation' => 50_000,
        'operations' => [],
    ],
];
