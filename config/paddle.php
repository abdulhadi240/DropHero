<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Paddle API Key
    |--------------------------------------------------------------------------
    |
    | This is your Paddle API key, which allows server-side API requests.
    |
    */
    'api_key' => env('PADDLE_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Paddle Client-Side Token
    |--------------------------------------------------------------------------
    |
    | Used for client-side JavaScript integrations with Paddle.
    |
    */
    'client_side_token' => env('PADDLE_CLIENT_SIDE_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Paddle Webhook Secret
    |--------------------------------------------------------------------------
    |
    | This is used to verify webhook requests from Paddle.
    |
    */
    'webhook_secret' => env('PADDLE_WEBHOOK_SECRET'),

    'seller_id'=> env('PADDLE_SELLER_ID'),

    'checkout_url' => env('PADDLE_CHECKOUT_URL'),
    'base_url' => env('PADDLE_BASE_URL'),
];
