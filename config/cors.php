<?php

use App\Support\CorsOrigins;

/*
| CORS for the API, applied by Laravel's global HandleCors middleware.
| Allowed origins: ACCESS_CONTROL_ALLOW_ORIGIN plus ACCESS_CONTROL_ALLOW_ORIGIN_SPECIFIC
| (both comma-separated). Credentials stay off, as in the old canonizer-service.
*/
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => CorsOrigins::parse(
        env('ACCESS_CONTROL_ALLOW_ORIGIN'),
        env('ACCESS_CONTROL_ALLOW_ORIGIN_SPECIFIC')
    ),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 86400,
    'supports_credentials' => false,
];
