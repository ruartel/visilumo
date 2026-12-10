<?php

/*
| Visibora application configuration.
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
        'ai' => env('VISIBORA_AI_DRIVER', env('VISIBORA_PROVIDER_DRIVER', 'fake')),
        'search' => env('VISIBORA_SEARCH_DRIVER', env('VISIBORA_PROVIDER_DRIVER', 'fake')),
        'business_data' => env('VISIBORA_BUSINESS_DATA_DRIVER', env('VISIBORA_PROVIDER_DRIVER', 'fake')),
        'website_audit' => env('VISIBORA_WEBSITE_AUDIT_DRIVER', env('VISIBORA_PROVIDER_DRIVER', 'fake')),
        'payment' => env('VISIBORA_PAYMENT_DRIVER', 'fake'),
        'invoice' => env('VISIBORA_INVOICE_DRIVER', 'fake'),
    ],

    'cost_control' => [
        // Emergency stop for all paid outbound API calls. Overridable at runtime in admin.
        'kill_switch' => (bool) env('VISIBORA_API_KILL_SWITCH', false),
        // Global daily budget in micro-USD (1 USD = 1,000,000). NULL = no global cap.
        'daily_budget_micros' => env('VISIBORA_DAILY_API_BUDGET_MICROS') !== null
            ? (int) env('VISIBORA_DAILY_API_BUDGET_MICROS') : 5_000_000,
    ],

    'billing' => [
        'currency' => 'ILS',
        'fake_webhook_secret' => env('VISIBORA_FAKE_WEBHOOK_SECRET', 'local-fake-webhook-secret'),
    ],

    'rate_limits' => [
        'business_writes_per_minute' => 30,
    ],
];
