<?php

declare(strict_types=1);

/*
 * Only the Next.js web app may call the API from a browser, with cookies
 * (Sanctum SPA auth). The capture endpoint /h/* is not listed: webhook
 * senders are servers, not browsers.
 */
return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => [rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Content-Type', 'X-Viewer-Secret', 'X-XSRF-TOKEN', 'X-Requested-With', 'X-Socket-ID'],

    'exposed_headers' => [],

    'max_age' => 600,

    'supports_credentials' => true,

];
