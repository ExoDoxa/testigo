<?php

return [
    // Shows the test bench and the simulated store.
    'demo' => (bool) env('TESTIGO_DEMO', false),

    // Outside a local environment the panel stays closed until this is set.
    'panel_password' => env('TESTIGO_PANEL_PASSWORD'),

    // Bearer token for the read API. Without it the API answers 503.
    'api_token' => env('TESTIGO_API_TOKEN'),

    'max_payload_bytes' => 64 * 1024,

    'ai' => [
        'enabled' => (bool) env('TESTIGO_AI', false),
        'model' => env('TESTIGO_AI_MODEL', 'claude-opus-5-6'),
    ],
];
