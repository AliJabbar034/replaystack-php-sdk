<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | API Key
    |--------------------------------------------------------------------------
    |
    | Your ReplayStack project API key. Generated from the ReplayStack dashboard.
    | If left null the SDK will refuse to start unless `REPLAYSTACK_API_KEY` is
    | set in the environment.
    |
    */
    'api_key' => env('REPLAYSTACK_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Endpoint / Ingest URL
    |--------------------------------------------------------------------------
    */
    'endpoint' => env('REPLAYSTACK_ENDPOINT', 'https://api.replaystack.co'),
    'ingest_url' => env('REPLAYSTACK_INGEST_URL'),

    /*
    |--------------------------------------------------------------------------
    | Service Identity
    |--------------------------------------------------------------------------
    */
    'service_name' => env('REPLAYSTACK_SERVICE_NAME', env('APP_NAME')),
    'environment' => env('REPLAYSTACK_ENVIRONMENT', env('APP_ENV', 'production')),
    'app_version' => env('REPLAYSTACK_APP_VERSION'),
    'commit_hash' => env('REPLAYSTACK_COMMIT_HASH'),

    /*
    |--------------------------------------------------------------------------
    | Runtime tuning
    |--------------------------------------------------------------------------
    */
    'enabled' => (bool) env('REPLAYSTACK_ENABLED', true),
    'timeout_seconds' => (float) env('REPLAYSTACK_TIMEOUT_SECONDS', 2.5),
    'max_retries' => (int) env('REPLAYSTACK_RETRIES', 1),
    'sample_rate' => (float) env('REPLAYSTACK_SAMPLE_RATE', 1.0),
    'capture_success' => (bool) env('REPLAYSTACK_CAPTURE_SUCCESS', true),
    'max_payload_bytes' => (int) env('REPLAYSTACK_MAX_PAYLOAD_SIZE_BYTES', 524288),
    'max_breadcrumbs' => (int) env('REPLAYSTACK_MAX_BREADCRUMBS', 50),
    'offline_queue_max' => (int) env('REPLAYSTACK_OFFLINE_QUEUE_MAX', 100),
    'flush_interval_seconds' => (float) env('REPLAYSTACK_FLUSH_INTERVAL_SECONDS', 0.0),
    'flush_on_shutdown' => (bool) env('REPLAYSTACK_FLUSH_ON_SHUTDOWN', true),
    'process_guards' => (bool) env('REPLAYSTACK_PROCESS_GUARDS', true),

    /*
    |--------------------------------------------------------------------------
    | Masking / Ignored paths
    |--------------------------------------------------------------------------
    */
    'mask_fields' => [
        // 'phone_number', 'ssn', ...
    ],
    'ignored_paths' => [
        '/horizon*',
        '/telescope*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware
    |--------------------------------------------------------------------------
    */
    'middleware' => [
        'enabled' => (bool) env('REPLAYSTACK_MIDDLEWARE_ENABLED', true),
        'ignored_paths' => [
            '/health',
            '/metrics',
            '/favicon.ico',
        ],
    ],
];
