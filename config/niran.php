<?php

return [
    /*
    |--------------------------------------------------------------------------
    | UptimeRobot API
    |--------------------------------------------------------------------------
    |
    | Seluruh monitor diambil dalam satu panggilan berhalaman lalu di-cache,
    | supaya paket gratis (10 permintaan/menit) tidak pernah tertabrak.
    |
    */
    'api_url' => env('NIRAN_API_URL', 'https://api.uptimerobot.com/v3'),
    'api_key' => env('NIRAN_API_KEY'),
    'cache_ttl' => (int) env('NIRAN_CACHE_TTL', 300),
    'timeout' => (int) env('NIRAN_TIMEOUT', 10),
];
