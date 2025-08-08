<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'http://localhost:3000',
        'https://drophero.app',
        'https://www.drophero.app',
        'https://api.drophero.app',
        'https://www.facebook.com',
        'https://facebook.com',
        'https://graph.facebook.com',
        'https://www.graph.facebook.com',
    ],

    'allowed_origins_patterns' => [
        'https://*.facebook.com',
        'https://*.fbcdn.net',
        'https://*.drophero.app',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
