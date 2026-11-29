<?php

return [
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'login_config_id' => env('META_LOGIN_CONFIG_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'redirect_uri' => env('META_REDIRECT_URI'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        'graph_version' => env('META_GRAPH_VERSION', 'v27.0'),
        'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
    ],
];
