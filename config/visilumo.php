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
    ],
];
