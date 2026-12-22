<?php
// Card and mobile-wallet payment for GO orders. Off until the server's .env carries the gateway's own keys.
return [
    'enabled' => env('GO_ORDER_PAYMENTS_ENABLED', false),
    'secret_key' => env('PAYMOB_SECRET_KEY'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'api_key' => env('PAYMOB_API_KEY'),
    'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
    'is_live' => env('GO_PAYMENTS_LIVE'),
    'methods' => [
        'card' => env('PAYMOB_CARD_INTEGRATION_ID'),
        'mobile_wallet' => env('PAYMOB_MOBILE_WALLET_INTEGRATION_ID'),
    ],
];
