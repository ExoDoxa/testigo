<?php

return [
    // Shows the test bench and the simulated store.
    'demo' => (bool) env('TESTIGO_DEMO', false),

    // Outside a local environment the panel stays closed until this is set.
    'panel_password' => env('TESTIGO_PANEL_PASSWORD'),

    // Bearer token for the read API. Without it the API answers 503.
    'api_token' => env('TESTIGO_API_TOKEN'),

    // Only for showing times. They are stored in UTC.
    'timezone' => env('TESTIGO_TIMEZONE', 'UTC'),

    'max_payload_bytes' => 64 * 1024,

    'ai' => [
        'enabled' => (bool) env('TESTIGO_AI', false),

        // The first one answers; the others step in, in this order, when it fails.
        'providers' => array_values(array_filter(array_map('trim', explode(',', (string) env('TESTIGO_AI_PROVIDERS', 'anthropic'))))),

        'connections' => [
            'anthropic' => [
                'driver' => 'anthropic',
                'model' => env('TESTIGO_ANTHROPIC_MODEL', 'claude-opus-5-6'),
            ],
            'openai' => [
                'driver' => 'openai',
                'url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
                'key' => env('OPENAI_API_KEY'),
                'model' => env('TESTIGO_OPENAI_MODEL', 'gpt-6.3-astra'),
                // With store off, the reasoning travels encrypted so the model can pick it up on the next turn.
                'options' => ['reasoning' => ['effort' => 'medium'], 'include' => ['reasoning.encrypted_content']],
            ],
            // Runs on your own computer: free, and nothing leaves it.
            'ollama' => [
                'driver' => 'openai',
                'url' => env('OLLAMA_URL', 'http://localhost:11434/v1'),
                'model' => env('TESTIGO_OLLAMA_MODEL', 'qwen2.5:7b'),
                'free' => true,
            ],
        ],

        // Dollars per million tokens, in and out. Checked on 2026-12-22.
        'prices' => [
            'claude-opus-5-6' => [4, 20],
            'claude-sonnet-5-6' => [2, 10],
            'gpt-6.3-astra' => [8, 40],
            'gpt-6.2-sol' => [2, 10],
        ],
    ],
];
