<?php

/*
| CORS (P1-01, D11; closes TD-005). The web app is served from its own origin (CloudFront from the
| Staging chunk; Vite locally, which proxies /api so local development is same-origin). Only the
| configured web origins may call the API from a browser. Bearer tokens, no cookies: no credentials.
*/

$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5180')),
)));

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PATCH', 'PUT', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 600,

    'supports_credentials' => false,

];
